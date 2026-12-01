<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\CommercialSolution;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionStateChange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The existing manual contract and charge flow, limited to the launch trial. */
class FreeTrial
{
    public const PLAN = 'acerca-prueba-30-dias';

    public const SOLUTIONS = [
        'product-sheets' => ['active_product_sheets' => 100],
        'appointments' => ['staff_count' => 10], 'loyalty' => ['active_customers' => null],
        'menu' => ['menu_views_monthly' => null],
        'microsite' => [], 'leads' => [], 'smart-links' => [], 'reviews' => [],
    ];

    public function initializeOffer(): Plan
    {
        return DB::transaction(function () {
            $plan = Plan::firstOrCreate(['slug' => self::PLAN], ['name' => 'Prueba gratuita de 30 días',
                'price' => 0, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
            $plan = Plan::lockForUpdate()->findOrFail($plan->id);
            if (! $plan->is_active || Money::cents($plan->price) !== 0 || $plan->currency !== 'MXN' || $plan->billing_interval !== 'monthly') {
                throw ValidationException::withMessages(['plan_id' => 'La oferta interna de prueba no coincide con las condiciones aprobadas.']);
            }
            CommercialSolution::firstOrCreate(['slug' => 'product-sheets'], CommercialCapabilities::CATALOG['product-sheets']);
            foreach (self::SOLUTIONS as $slug => $limits) {
                $solution = CommercialSolution::where('slug', $slug)->where('is_active', true)->firstOrFail();
                $row = $plan->solutions()->firstOrCreate(['commercial_solution_id' => $solution->id],
                    ['limits' => $limits, 'limits_schema_version' => CommercialSolutionMetrics::VERSION]);
                if ((array) $row->limits != $limits) {
                    throw ValidationException::withMessages(['plan_id' => 'Capacidades de prueba incompatibles.']);
                }
            }
            if ($plan->solutions()->count() !== count(self::SOLUTIONS)) {
                throw ValidationException::withMessages(['plan_id' => 'Servicios de prueba incompatibles.']);
            }

            return $plan;
        });
    }

    public function period(): array
    {
        $start = CarbonImmutable::now(config('acerca.timezone'));

        return [$start, $start->addDays(30)];
    }

    public function start(Organization $organization, ?int $offerId = null): Subscription
    {
        return app(AgendaTransaction::class)->run($organization->id, function ($organization) use ($offerId) {
            PermanentDemo::assertBillable($organization->id);
            if ($organization->subscriptions()->where('is_free_trial', true)->exists()) {
                throw ValidationException::withMessages(['plan_id' => 'Esta organización ya utilizó su prueba gratuita.']);
            }
            if ($organization->subscriptions()->where('is_current', true)->exists()) {
                throw ValidationException::withMessages(['plan_id' => 'La organización ya tiene una contratación vigente.']);
            }
            if ($offerId === null) {
                throw ValidationException::withMessages(['trial_offer_plan_id' => 'Selecciona una oferta para iniciar la prueba.']);
            }
            $plan = $this->initializeOffer();
            $offer = $this->paidOffer($offerId);
            $snapshot = app(CommercialTerms::class)->freeze($offer);
            [$start, $end] = $this->period();
            $end = $end->utc();
            $trial = $organization->subscriptions()->create(['plan_id' => $plan->id, 'is_free_trial' => true,
                'is_current' => true, 'status' => 'trial', 'starts_at' => $start->utc(),
                'trial_ends_at' => $end, 'renews_at' => $end, 'amount' => 0, 'currency' => 'MXN',
                'billing_interval' => 'monthly', 'billing_mode' => 'manual']);
            $trial->forceFill(['trial_offer_plan_id' => $offerId, 'trial_offer_revision' => 1])->save();
            app(CommercialTerms::class)->apply($trial, $snapshot, auth()->id());
            $this->offerHistory($trial, null, $snapshot, 'Oferta inicial de evaluación');

            return $trial->refresh();
        });
    }

    private function paidOffer(int $id): Plan
    {
        $plan = Plan::where('is_active', true)->where('slug', '!=', self::PLAN)->where('price', '>', 0)
            ->where('currency', 'MXN')->where('billing_interval', 'monthly')->lockForUpdate()->findOrFail($id);
        if (! $plan->solutions()->exists()) {
            throw ValidationException::withMessages(['plan_id' => 'La oferta no tiene soluciones configuradas.']);
        }

        return $plan;
    }

    private function offerHistory(Subscription $trial, ?array $before, array $after, string $reason): void
    {
        DB::table('organization_notes')->insert(['organization_id' => $trial->organization_id, 'user_id' => auth()->id(),
            'note' => 'Oferta de prueba: '.json_encode(['subscription_id' => $trial->id, 'offer_id' => $trial->trial_offer_plan_id,
                'revision' => $trial->trial_offer_revision, 'before' => $before, 'after' => $after, 'reason' => $reason], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => now(), 'updated_at' => now()]);
    }

    public function changeOffer(Organization $organization, int $offerId, int $revision, string $reason): Subscription
    {
        return app(AgendaTransaction::class)->run($organization->id, function ($organization) use ($offerId, $revision, $reason) {
            PermanentDemo::assertBillable($organization->id);
            $trial = $organization->subscriptions()->where('is_free_trial', true)->lockForUpdate()->firstOrFail();
            abort_unless($organization->is_active && $trial->trial_offer_plan_id && $trial->trial_ends_at->isFuture(), 422);
            // Advance payment may mark the future contract current; effective coverage remains the trial.
            abort_unless($organization->fresh()->currentSubscription?->id === $trial->id, 422);
            if ($trial->trial_offer_plan_id === $offerId && $trial->trial_offer_revision === $revision + 1) {
                return $trial;
            }
            if ($trial->trial_offer_revision !== $revision || ! filled($reason) || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages(['trial_offer_plan_id' => 'La oferta cambió. Recarga y confirma el motivo.']);
            }
            if ($trial->trial_offer_plan_id === $offerId) {
                return $trial;
            }
            $plan = $this->paidOffer($offerId);
            $snapshot = app(CommercialTerms::class)->freeze($plan);
            app(TrialOfferCapacity::class)->assertFits($organization, $snapshot, 'trial_offer_plan_id');
            $before = ['offer_id' => $trial->trial_offer_plan_id, 'revision' => $trial->trial_offer_revision,
                'solutions' => $trial->solutions()->get()->map(fn ($row) => $row->getAttributes())->all()];
            // Only this new trial mode changes its operational snapshot; prior versions are retained in notes.
            $trial->solutions()->delete();
            foreach ($snapshot['solutions'] as $row) {
                $trial->solutions()->create($row);
            }
            $trial->forceFill(['trial_offer_plan_id' => $plan->id, 'trial_offer_revision' => $revision + 1])->save();
            $this->offerHistory($trial, $before, $snapshot, $reason);

            return $trial->refresh();
        });
    }

    public function replaceable(Subscription $selected): bool
    {
        // Even failed provider attempts need reconciliation before changing their charge.
        return $selected->trial_subscription_id !== null && ! $selected->is_current && ! $selected->paid_through && $selected->status === 'suspended'
            && ! $selected->payments()->exists()
            && ! DB::table('billing_operations')->where('organization_id', $selected->organization_id)
                ->where(function ($q) use ($selected) {
                    $q->where('subscription_id', $selected->id)->orWhereIn('charge_id', $selected->charges()->select('id'));
                })->exists()
            && $selected->charges()->count() === $selected->charges()->where('status', 'cancelled')->count()
            && ! $selected->charges()->where(function ($q) {
                $q->where('status', '!=', 'cancelled')->orWhereNotNull('provider')->orWhereNotNull('provider_environment')
                    ->orWhereNotNull('provider_account_id')->orWhereNotNull('provider_invoice_id')->orWhereNotNull('period_start')
                    ->orWhereNotNull('period_end')->orWhereHas('payments');
            })->exists();
    }

    public function select(Organization $organization, int $planId, ?int $previousId = null, ?string $reason = null): Subscription
    {
        return app(AgendaTransaction::class)->run($organization->id, function ($organization) use ($planId, $previousId, $reason) {
            PermanentDemo::assertBillable($organization->id);
            $trial = $organization->subscriptions()->where('is_free_trial', true)->lockForUpdate()->firstOrFail();
            $selected = $organization->subscriptions()->where('trial_subscription_id', $trial->id)->where('status', '!=', 'cancelled')->lockForUpdate()->first();
            if ($selected) {
                if ($selected->plan_id !== $planId) {
                    $selected->charges()->lockForUpdate()->get();
                    if (! $this->replaceable($selected)) {
                        throw ValidationException::withMessages(['plan_id' => 'La selección tiene una orden, pagos o una operación pendiente de conciliación. Solicita asistencia.']);
                    }
                    if ($previousId !== $selected->id || ! filled($reason) || mb_strlen($reason) > 500) {
                        throw ValidationException::withMessages(['plan_id' => 'Confirma la selección actual y el motivo antes de sustituirla. Recarga si cambió.']);
                    }
                    abort_unless($trial->is_current && $organization->is_active, 422);
                    $previous = $selected;
                } else {
                    abort_unless($organization->is_active, 422);

                    return $selected; // Repeated preference cannot create an order.
                }
            }
            if (! $selected && $previousId !== null) {
                throw ValidationException::withMessages(['plan_id' => 'La preferencia cambió. Recarga.']);
            }
            abort_unless($trial->is_current && $organization->is_active, 422);
            $plan = Plan::where('is_active', true)->where('slug', '!=', self::PLAN)
                ->where('currency', 'MXN')->where('billing_interval', 'monthly')->where('price', '>', 0)
                ->lockForUpdate()->findOrFail($planId);
            $terms = app(CommercialTerms::class)->freeze($plan);
            if (! $terms['confirmed']) {
                throw ValidationException::withMessages(['plan_id' => 'El plan no tiene servicios configurados.']);
            }
            app(TrialOfferCapacity::class)->assertFits($organization, $terms);
            if (isset($previous)) {
                // Historical cancelled charges remain untouched; only an unencumbered preference can be replaced.
                $before = SubscriptionStateChange::snapshot($previous);
                $previous->update(['status' => 'cancelled', 'is_current' => false, 'cancelled_at' => now(), 'ends_at' => now()]);
                SubscriptionStateChange::create(['organization_id' => $organization->id, 'subscription_id' => $previous->id,
                    'user_id' => auth()->id(), 'from_status' => $before['status'], 'to_status' => 'cancelled',
                    'metadata' => SubscriptionStateChange::evidence('trial_preference_replaced', $reason ?? 'Cambio de preferencia durante la prueba',
                        ['type' => 'trial_subscription', 'id' => $trial->id], $before, SubscriptionStateChange::snapshot($previous), $previous->starts_at, $previous->paid_through)]);
            }
            $start = $trial->trial_ends_at->isFuture() ? $trial->trial_ends_at : CarbonImmutable::now();
            $selected = $organization->subscriptions()->create(['trial_subscription_id' => $trial->id,
                'plan_id' => $plan->id, 'is_current' => false, 'status' => 'suspended', 'starts_at' => $start,
                'amount' => $plan->price, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'billing_mode' => 'manual']);
            app(CommercialTerms::class)->apply($selected, $terms, auth()->id());

            if (isset($previous)) {
                DB::table('organization_notes')->insert(['organization_id' => $organization->id, 'user_id' => auth()->id(),
                    'note' => 'Cambio de plan anticipado: contrato '.$previous->id.' (plan '.$previous->plan_id.') → '.$selected->id.' (plan '.$plan->id.'). Preferencia anterior conservada en historial. Sin nuevo cargo. Motivo: '.$reason,
                    'created_at' => now(), 'updated_at' => now()]);
            }

            return $selected->refresh();
        });
    }

    public function prepareFirstCharge(Organization $organization, int $selectionId, string $quote): Charge
    {
        return app(TrialFirstOrder::class)->prepare($organization, $selectionId, $quote);
    }

    public function confirm(Subscription $selected, Charge $charge, CarbonImmutable $paidAt): ContractualCoverageResult
    {
        // Called only by the verified-payment path, holding the organization lock.
        // Capacity was checked at selection. Later growth must not reject an
        // approved payment: preserve resources and enforce limits on new ones.
        $trial = Subscription::whereKey($selected->trial_subscription_id)->lockForUpdate()->firstOrFail();
        abort_unless($selected->status !== 'cancelled' && $trial->is_free_trial && $trial->organization_id === $selected->organization_id
            && $charge->subscription_id === $selected->id && $charge->organization_id === $selected->organization_id
            && $charge->status === 'paid' && $charge->balanceCents() === 0, 422);
        if ($selected->paid_through) {
            throw ValidationException::withMessages(['charge' => 'La primera mensualidad ya fue aplicada.']);
        }
        $start = $trial->trial_ends_at->gt($paidAt) ? $trial->trial_ends_at : $paidAt;
        $trial->update(['is_current' => false]);
        $selected->update(['is_current' => true, 'status' => 'active', 'starts_at' => $start]);
        $end = app(ContractualCoverageService::class)->periodEnd($selected->refresh(), $start);

        return app(ContractualCoverageService::class)->apply($selected, $charge, $paidAt, $start, $end, auth()->id());
    }
}
