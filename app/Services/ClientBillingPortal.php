<?php

namespace App\Services;

use App\Billing\ClientCheckoutEligibility;
use App\Models\Charge;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Tenancy\OrganizationContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ClientBillingPortal
{
    private const CHARGES_PER_PAGE = 10;

    public function __construct(
        private ChargeSummaryQuery $charges,
        private SubscriptionStatusService $subscriptions,
        private ClientCheckoutEligibility $checkoutEligibility,
        private OrganizationContext $context,
    ) {}

    public function for(Organization $organization): array
    {
        $organization->loadMissing(['currentSubscription.plan', 'currentSubscription.solutions']);
        $subscription = $organization->currentSubscription;
        $chargeQuery = $this->charges->query()->where('charges.organization_id', $organization->id);
        $balance = $this->balance($chargeQuery);
        $charges = $chargeQuery->latest('charges.id')->paginate(self::CHARGES_PER_PAGE, ['*'], 'charges_page')->withQueryString();
        $canInitiateCheckout = $this->context->role === 'organization_admin';
        $charges->through(fn (Charge $charge) => $this->charge($charge, $organization, $canInitiateCheckout));
        $payments = $organization->payments()->with('charge:id,concept')->latest('paid_at')->latest('id')
            ->paginate(10, ['*'], 'payments_page')->withQueryString();
        $payments->through(fn (Payment $payment) => $this->payment($payment));

        return ['organization' => $organization, 'subscription' => $subscription ? $this->subscription($subscription) : null,
            'state' => $this->state($this->subscriptions->status($organization), $subscription),
            'balance' => $balance,
            'charges' => $charges, 'payments' => $payments,
            'mercadopago_checkout_blocked' => config('mercadopago.environment') === 'production'
                && (bool) $organization->mercadopago_checkout_blocked];
    }

    public function dashboard(Organization $organization): array
    {
        $chargeQuery = $this->charges->query()->where('charges.organization_id', $organization->id);
        $balance = $this->balance($chargeQuery);
        $outstanding = clone $chargeQuery;
        $this->charges->outstanding($outstanding);
        $today = now(config('acerca.timezone'))->toDateString();
        $candidates = $outstanding
            ->orderByRaw('CASE WHEN charges.due_date < ? THEN 0 ELSE 1 END', [$today])
            ->orderBy('charges.due_date')
            ->orderBy('charges.created_at')
            ->orderBy('charges.id')
            ->lazy(100);
        $canInitiateCheckout = $this->context->role === 'organization_admin';
        $preview = collect();
        $eligible = null;

        foreach ($candidates as $index => $charge) {
            $presented = $this->charge($charge, $organization, $canInitiateCheckout);
            if ($index < 3) {
                $preview->push($presented);
            }
            if ($eligible === null && $presented['checkout_eligible']) {
                $eligible = $presented;
            }
            if ($preview->count() === 3 && $eligible !== null) {
                break;
            }
        }

        $action = $eligible ?? $preview->first();
        $priority = $preview->first();
        $hasBalance = $balance['pending_count'] > 0;
        $subscription = $organization->currentSubscription;
        $trial = $subscription && ($subscription->is_free_trial || $subscription->status === 'trial');
        $contractDate = $trial ? $subscription->trial_ends_at
            : ($subscription?->cancel_at_period_end ? ($subscription->paid_through ?? $subscription->ends_at) : $subscription?->renews_at);

        return [
            'state' => $hasBalance ? 'pending' : 'current',
            'status_label' => $hasBalance ? 'Pago pendiente' : 'Al corriente',
            'message' => $hasBalance
                ? 'Tienes pagos pendientes. Puedes revisarlos y pagarlos desde aquí.'
                : 'No tienes pagos pendientes.',
            'balance' => $balance,
            'contract_date_label' => $trial ? 'Tu prueba termina' : ($subscription?->cancel_at_period_end ? 'Cobertura hasta' : 'Próxima renovación'),
            'contract_date' => $this->date($contractDate),
            'paid_through' => $this->date($subscription?->paid_through),
            'charges' => $preview->all(),
            'next_due_label' => ($priority['status'] ?? null) === 'overdue' ? 'Vencido desde' : 'Próximo vencimiento',
            'next_due' => $priority['due'] ?? null,
            'next_due_iso' => $priority['due_iso'] ?? null,
            'action_charge_id' => $action['id'] ?? null,
            'action_charge_concept' => $action['concept'] ?? null,
            'action_charge_in_preview' => $action
                ? $preview->contains(fn (array $charge) => $charge['id'] === $action['id'])
                : false,
            'action_page' => $action ? $this->portalPage($organization, $action['id']) : null,
            'checkout_available' => $eligible !== null,
        ];
    }

    private function subscription(Subscription $subscription): array
    {
        return ['name' => $subscription->plan->name, 'price' => Money::format(app(LoyaltyCommercial::class)->monthlyCents($subscription)),
            'currency' => $subscription->currency, 'interval' => Plan::INTERVALS[$subscription->billing_interval] ?? $subscription->billing_interval,
            'starts' => $this->date($subscription->starts_at), 'renews' => $this->date($subscription->renews_at),
            'billing_mode' => $subscription->billing_mode,
            'solutions' => $subscription->solutions->pluck('solution_name_snapshot')->filter()->values()->all()];
    }

    private function state(string $status, ?Subscription $subscription): array
    {
        if (! $subscription) {
            return ['code' => 'missing', 'label' => 'Sin suscripción asociada',
                'title' => 'No encontramos una suscripción activa asociada a esta cuenta.',
                'message' => 'Tu portal y la información de tu negocio permanecen disponibles.', 'facts' => []];
        }
        if ($subscription->cancel_at_period_end && in_array($status, ['active', 'trial'], true)) {
            $end = $subscription->paid_through ?? $subscription->ends_at ?? $subscription->trial_ends_at;

            return ['code' => 'cancelled', 'label' => 'Cancelación programada',
                'title' => 'Tu suscripción no se renovará al finalizar el periodo actual.',
                'message' => 'Conservas el servicio y el acceso hasta la fecha indicada.',
                'facts' => array_filter(['Servicio disponible hasta' => $this->date($end)])];
        }

        return match ($status) {
            'trial' => ['code' => 'trial', 'label' => 'Periodo de prueba', 'title' => 'Tu servicio está en periodo de prueba.',
                'message' => 'Para continuar utilizando los servicios después de esta fecha será necesario activar un periodo pagado.',
                'facts' => array_filter(['Tu prueba termina' => $this->date($subscription->trial_ends_at)])],
            'active' => ['code' => 'active', 'label' => 'Activo', 'title' => 'Tu servicio está activo.',
                'message' => 'Tus servicios contratados están disponibles normalmente.', 'facts' => array_filter([
                    'Servicio activo hasta' => $this->date($subscription->paid_through ?? $subscription->ends_at ?? $subscription->renews_at),
                    'Próxima renovación' => $this->date($subscription->renews_at)])],
            'past_due' => ['code' => 'past_due', 'label' => 'Pago pendiente', 'title' => 'No hemos confirmado la renovación de tu servicio.',
                'message' => 'Tus servicios continúan funcionando temporalmente durante el periodo de gracia.', 'facts' => array_filter([
                    'La cobertura pagada terminó' => $this->date($subscription->paid_through ?? $subscription->renews_at),
                    'Servicios disponibles hasta' => $this->date($subscription->grace_ends_at),
                    'Días restantes de gracia' => $this->graceDays($subscription)], fn ($value) => $value !== null)],
            'expired' => ['code' => 'expired', 'label' => 'Servicio pausado', 'title' => 'Tus servicios públicos están temporalmente pausados.',
                'message' => 'Tu cuenta y tu información permanecen disponibles hasta que se registre un nuevo periodo pagado.',
                'facts' => array_filter(['Servicio pausado desde' => $this->date($subscription->grace_ends_at ?? $subscription->paid_through ?? $subscription->ends_at ?? $subscription->renews_at)])],
            'suspended' => ['code' => 'suspended', 'label' => 'Suspendido', 'title' => 'El servicio se encuentra suspendido.',
                'message' => 'Contacta a ACERCA para revisar tu cuenta.', 'facts' => []],
            'cancelled' => ['code' => 'cancelled', 'label' => 'Suscripción finalizada', 'title' => 'Tu suscripción ha finalizado.',
                'message' => 'Tu cuenta y tu historial permanecen disponibles.', 'facts' => array_filter([
                    'Finalizó el' => $this->date($subscription->paid_through ?? $subscription->ends_at ?? $subscription->trial_ends_at)])],
            'scheduled' => ['code' => 'scheduled', 'label' => 'Por iniciar', 'title' => 'Tu suscripción todavía no inicia.',
                'message' => 'El servicio estará disponible a partir de la fecha acordada.',
                'facts' => array_filter(['Inicia el' => $this->date($subscription->starts_at)])],
            default => ['code' => $status, 'label' => 'Estado en revisión', 'title' => 'Estamos revisando el estado de tu servicio.',
                'message' => 'Tu información permanece disponible.', 'facts' => []],
        };
    }

    private function charge(Charge $charge, Organization $organization, bool $canInitiateCheckout): array
    {
        $status = $charge->displayStatus();
        $labels = ['pending' => 'Pendiente', 'partial' => 'Pago parcial', 'overdue' => 'Vencido', 'paid' => 'Pagado', 'waived' => 'Condonado', 'adjusted' => 'Liquidado con ajuste', 'cancelled' => 'Cancelado'];
        $period = $charge->period_start && $charge->period_end ? $this->date($charge->period_start).' → '.$this->date($charge->period_end) : null;

        return ['id' => $charge->id, 'concept' => $charge->concept, 'kind' => $charge->kind,
            'kind_label' => $charge->kind === 'subscription' ? 'Suscripción' : 'Cargo extraordinario',
            'amount' => Money::format(Money::cents($charge->amount)), 'paid' => Money::format($charge->paidCents()),
            'adjusted' => Money::format($charge->adjustedCents()),
            'balance' => Money::format($charge->balanceCents()), 'status' => $status, 'status_label' => $labels[$status] ?? $status,
            'due' => $this->dateOnly($charge->due_date), 'due_iso' => $charge->due_date?->toDateString(), 'period' => $period,
            'pending_period' => $charge->kind === 'subscription' && ! $period && $charge->balanceCents() > 0,
            'partial_contract' => $charge->kind === 'subscription' && $charge->paidCents() > 0 && $charge->balanceCents() > 0,
            'checkout_eligible' => $canInitiateCheckout && $this->checkoutEligibility->allows($charge, $organization)];
    }

    private function balance(Builder $chargeQuery): array
    {
        $outstanding = DB::query()->fromSub((clone $chargeQuery)->toBase(), 'portal_charges')
            ->where('balance_amount', '>', 0);
        $balance = (clone $outstanding)->sum('balance_amount');
        $balanceCents = Money::cents(number_format((float) $balance, 2, '.', ''));
        $pendingChargeCount = (clone $outstanding)->count();

        return ['cents' => $balanceCents, 'formatted' => Money::format($balanceCents), 'pending_count' => $pendingChargeCount];
    }

    private function portalPage(Organization $organization, int $chargeId): int
    {
        $newerCharges = Charge::query()
            ->where('organization_id', $organization->id)
            ->where('id', '>', $chargeId)
            ->count();

        return intdiv($newerCharges, self::CHARGES_PER_PAGE) + 1;
    }

    private function payment(Payment $payment): array
    {
        return ['date' => $this->date($payment->paid_at), 'concept' => $payment->concept, 'charge' => $payment->charge?->concept,
            'amount' => Money::format(Money::cents($payment->amount)),
            'method' => Payment::METHODS[$payment->payment_method] ?? ucfirst(str_replace('_', ' ', $payment->payment_method)),
            'reference' => $payment->reference,
            'origin' => $payment->origin === 'provider' && $payment->provider === 'mercadopago' ? 'Mercado Pago' : null];
    }

    private function date($date): ?string
    {
        return $date ? CarbonImmutable::parse($date)->setTimezone(config('acerca.timezone'))->locale('es')->translatedFormat('j F Y') : null;
    }

    private function dateOnly($date): ?string
    {
        return $date ? CarbonImmutable::parse($date->toDateString())->locale('es')->translatedFormat('j F Y') : null;
    }

    private function graceDays(Subscription $subscription): ?int
    {
        if (! $subscription->grace_ends_at) {
            return null;
        }

        return max(0, (int) now(config('acerca.timezone'))->startOfDay()->diffInDays($subscription->grace_ends_at->setTimezone(config('acerca.timezone'))->startOfDay(), false));
    }
}
