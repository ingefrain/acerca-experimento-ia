<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionStateChange;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class BillingService
{
    public function __construct(private AgendaTransaction $transaction, private ManualPaymentApplicationService $manualPayments) {}

    public function subscribe(Organization $organization, array $data): Subscription
    {
        return $this->transaction->run($organization->id, function () use ($organization, $data) {
            PermanentDemo::assertBillable($organization->id);
            $plan = Plan::where('is_active', true)->lockForUpdate()->findOrFail($data['plan_id']);
            if ($plan->slug === FreeTrial::PLAN) {
                if (empty($data['trial_offer_plan_id'])) {
                    throw ValidationException::withMessages(['trial_offer_plan_id' => 'Selecciona la oferta que el negocio evaluará durante sus 30 días.']);
                }

                return app(FreeTrial::class)->start($organization, (int) $data['trial_offer_plan_id']);
            }
            if ($organization->subscriptions()->where('is_current', true)->where(fn ($q) => $q->where('is_free_trial', true)
                ->orWhere(fn ($next) => $next->whereNotNull('trial_subscription_id')->where('starts_at', '>', now())))->exists()) {
                return app(FreeTrial::class)->select($organization, $plan->id, $data['previous_selection_id'] ?? null, $data['change_reason'] ?? null);
            }
            $terms = app(CommercialTerms::class);
            $snapshot = $terms->freeze($plan);
            if ($snapshot['solutions'] === []) {
                throw ValidationException::withMessages(['plan_id' => 'Este plan todavía no tiene soluciones configuradas. Completa sus inclusiones antes de utilizarlo en una suscripción.']);
            }
            $current = $organization->currentSubscription()->first();
            if ($current?->billing_mode === 'automatic' && (! $current->cancel_at_period_end || $current->paid_through?->isFuture() || $current->trial_ends_at?->isFuture())) {
                throw ValidationException::withMessages(['plan_id' => 'Cancela la renovación automática y espera al siguiente ciclo antes de asignar otro plan.']);
            }
            // The organization lock also serializes manual settlement and cancellation.
            // Replacing this contract would orphan its renewal or discard paid coverage.
            if ($current?->billing_mode === 'manual' && (
                $current->paid_through?->isFuture()
                || Charge::where('subscription_id', $current->id)->where('kind', 'subscription')->where('status', 'pending')->exists()
            )) {
                throw ValidationException::withMessages(['plan_id' => 'Resuelve los cargos contractuales pendientes y espera al término de la cobertura vigente antes de asignar otro plan.']);
            }
            $startsAt = $this->date($data['starts_at']);
            // Freeze the duration as dates; future default changes affect only new contracts.
            $trialEndsAt = $data['status'] === 'trial'
                ? $startsAt->addDays((int) config('mercadopago.trial_days')) : null;
            $organization->subscriptions()->where('is_current', true)->update(['is_current' => false]);

            $subscription = $organization->subscriptions()->create([
                'plan_id' => $plan->id, 'status' => $data['status'], 'starts_at' => $startsAt,
                'trial_ends_at' => $trialEndsAt,
                'renews_at' => $trialEndsAt ?? (empty($data['renews_at']) ? null : $this->date($data['renews_at'])),
                'ends_at' => null,
                'amount' => $plan->price, 'currency' => $plan->currency, 'billing_interval' => $plan->billing_interval,
                'notes' => $data['notes'] ?? null, 'is_current' => true,
            ]);
            $terms->apply($subscription, $snapshot, auth()->id());

            return $subscription->refresh();
        });
    }

    public function updateSubscription(Subscription $subscription, array $data): void
    {
        $this->transaction->run($subscription->organization_id, function () use ($subscription, $data) {
            $subscription->refresh();
            PermanentDemo::assertBillable($subscription->organization_id);
            if ($subscription->is_free_trial || $subscription->trial_subscription_id) {
                throw ValidationException::withMessages(['status' => 'Las condiciones de prueba y conversión no pueden modificarse desde este formulario.']);
            }
            if ($subscription->billing_mode === 'automatic') {
                throw ValidationException::withMessages(['status' => 'Las fechas y el estado de una suscripción automática se actualizan mediante Mercado Pago.']);
            }
            abort_unless($subscription->is_current, 422, 'Sólo se puede cambiar la suscripción vigente.');
            if ($data['status'] === 'active') {
                $organization = $subscription->organization;
                $organization->setRelation('currentSubscription', $subscription);
                if (in_array(app(SubscriptionStatusService::class)->status($organization), ['expired', 'past_due', 'suspended'], true)) {
                    throw ValidationException::withMessages(['status' => 'Usa la acción “Reactivar suscripción” para iniciar cobertura y registrar la autorización.']);
                }
            }
            $before = SubscriptionStateChange::snapshot($subscription);
            $subscription->update(['status' => $data['status'],
                'renews_at' => empty($data['renews_at']) ? null : $this->date($data['renews_at']),
                'ends_at' => array_key_exists('ends_at', $data) ? (empty($data['ends_at']) ? null : CarbonImmutable::parse($data['ends_at'], config('acerca.timezone'))->endOfDay()->utc()) : $subscription->ends_at, 'notes' => $data['notes'] ?? null]);
            if ($before['status'] !== $subscription->status) {
                SubscriptionStateChange::create([
                    'organization_id' => $subscription->organization_id, 'subscription_id' => $subscription->id,
                    'user_id' => auth()->id(), 'from_status' => $before['status'], 'to_status' => $subscription->status,
                    'metadata' => SubscriptionStateChange::evidence(
                        $subscription->status === 'suspended' ? 'administrative_suspension' : 'administrative_status_change',
                        filled($data['notes'] ?? null) ? $data['notes'] : 'Cambio administrativo de estado',
                        ['type' => 'subscription', 'id' => $subscription->id], $before,
                        SubscriptionStateChange::snapshot($subscription), $subscription->starts_at, $subscription->paid_through),
                ]);
            }
        });
    }

    public function charge(Organization $organization, array $data): Charge
    {
        if (auth()->user()?->isCommercialExecutive()) {
            abort_unless(CommercialAccess::allows(auth()->user(), 'admin.charges.store') && ($data['kind'] ?? null) === 'manual' && empty($data['subscription_id']) && ($data['currency'] ?? 'MXN') === 'MXN', 403);
        }

        return $this->transaction->run($organization->id, function () use ($organization, $data) {
            PermanentDemo::assertBillable($organization->id);
            $subscription = empty($data['subscription_id']) ? null : $organization->subscriptions()->findOrFail($data['subscription_id']);
            $kind = $data['kind'] ?? 'manual';
            $surcharge = 0;
            if ($subscription?->is_free_trial || ($subscription?->trial_subscription_id && (! $subscription->paid_through || $subscription->starts_at->isFuture()))) {
                throw ValidationException::withMessages(['subscription_id' => 'La prueba no genera cargos y su conversión utiliza una única orden.']);
            }
            if ($kind === 'subscription') {
                if (! $subscription || ! $subscription->is_current || $subscription->billing_mode !== 'manual') {
                    throw ValidationException::withMessages(['subscription_id' => 'Selecciona la suscripción manual vigente para un cargo contractual.']);
                }
                $surcharge = app(LoyaltyCommercial::class)->surchargeCents($subscription);
                if ($subscription->currency !== 'MXN' || Money::cents($subscription->amount) + $surcharge !== Money::cents($data['amount'])) {
                    throw ValidationException::withMessages(['amount' => 'La mensualidad debe coincidir con el importe contratado de la suscripción.']);
                }
            }

            return $organization->charges()->create([
                'subscription_id' => $subscription?->id, 'kind' => $kind, 'amount' => $data['amount'], 'currency' => 'MXN',
                'loyalty_surcharge_snapshot' => number_format($surcharge / 100, 2, '.', ''),
                'due_date' => $data['due_date'], 'concept' => $data['concept'], 'status' => 'pending', 'created_by' => auth()->id(),
            ]);
        });
    }

    public function pay(Charge $charge, array $data, int $userId): Payment
    {
        return $this->manualPayments->registerAndApply($charge, $data, $userId)->payment;
    }

    public function updateCharge(Organization $organization, Charge $charge, array $data): Charge
    {
        return $this->transaction->run($organization->id, function () use ($organization, $charge, $data) {
            $charge = Charge::whereKey($charge->id)->lockForUpdate()->firstOrFail();
            if ($charge->organization_id !== $organization->id) {
                throw ValidationException::withMessages(['charge' => 'El cargo no pertenece a la organización indicada.']);
            }
            if (filled($charge->provider) || filled($charge->provider_environment) || filled($charge->provider_account_id)
                || filled($charge->provider_invoice_id)) {
                throw ValidationException::withMessages(['charge' => 'Este cargo proviene de un proveedor de pagos y no puede modificarse manualmente.']);
            }
            if ($charge->payments()->exists()) {
                throw ValidationException::withMessages(['charge' => 'Este cargo ya tiene pagos registrados y no puede editarse directamente.']);
            }
            if ($charge->adjustments()->exists()) {
                throw ValidationException::withMessages(['charge' => 'Este cargo ya tiene ajustes registrados y no puede editarse directamente.']);
            }
            if ($charge->billingOperations()->activeCheckout()->exists()) {
                throw ValidationException::withMessages(['charge' => 'El cargo tiene un pago pendiente o incierto; resuélvelo antes de modificarlo.']);
            }
            if ($charge->status === 'cancelled') {
                throw ValidationException::withMessages(['charge' => 'Un cargo cancelado no puede editarse directamente.']);
            }
            if ($charge->period_start || $charge->period_end) {
                throw ValidationException::withMessages(['charge' => 'Este cargo ya materializó un periodo contractual y no puede editarse directamente.']);
            }

            $subscription = empty($data['subscription_id']) ? null
                : $organization->subscriptions()->lockForUpdate()->findOrFail($data['subscription_id']);
            if (Money::cents($charge->loyalty_surcharge_snapshot) > 0
                && ($data['kind'] !== $charge->kind || $subscription?->id !== $charge->subscription_id)) {
                throw ValidationException::withMessages(['charge' => 'El cargo conserva su contrato y suplemento originales.']);
            }
            if ($data['kind'] === 'subscription') {
                if (! $subscription || ! $subscription->is_current || $subscription->billing_mode !== 'manual') {
                    throw ValidationException::withMessages(['subscription_id' => 'Selecciona la suscripción manual vigente para un cargo contractual.']);
                }
                if ($subscription->currency !== $charge->currency || $charge->contractualCents($subscription) !== Money::cents($data['amount'])) {
                    throw ValidationException::withMessages(['amount' => 'La mensualidad debe coincidir con el importe y moneda de la suscripción.']);
                }
            }

            $charge->update([
                'kind' => $data['kind'],
                'subscription_id' => $subscription?->id,
                'amount' => $data['amount'],
                'due_date' => $data['due_date'],
                'concept' => $data['concept'],
            ]);

            return $charge->refresh();
        });
    }

    public function cancelCharge(Charge $charge): void
    {
        $this->transaction->run($charge->organization_id, function () use ($charge) {
            $charge = Charge::whereKey($charge->id)->lockForUpdate()->firstOrFail();
            if ($charge->payments()->exists()) {
                throw ValidationException::withMessages(['charge' => 'No se puede cancelar un cargo con pagos registrados.']);
            }
            if ($charge->adjustments()->exists() || $charge->period_start || $charge->period_end) {
                throw ValidationException::withMessages(['charge' => 'No se puede cancelar un cargo con ajustes o cobertura contractual registrados.']);
            }
            if ($charge->billingOperations()->activeCheckout()->exists()) {
                throw ValidationException::withMessages(['charge' => 'El cargo tiene un pago pendiente o incierto; resuélvelo antes de cancelarlo.']);
            }
            $charge->update(['status' => 'cancelled']);
        });
    }

    private function date(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, config('acerca.timezone'))->utc();
    }
}
