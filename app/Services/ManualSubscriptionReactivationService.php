<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionStateChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManualSubscriptionReactivationService
{
    public function __construct(
        private AgendaTransaction $transaction,
        private SubscriptionStatusService $statuses,
        private CoveragePeriodCalculator $periods,
    ) {}

    public function eligibility(Organization $organization): array
    {
        $subscription = $organization->currentSubscription;
        if ($organization->is_permanent_demo || ! $subscription || $subscription->is_free_trial
            || $subscription->trial_subscription_id || $subscription->billing_mode !== 'manual') {
            return ['eligible' => false, 'reason' => null, 'paid_through' => null];
        }

        if (! $organization->is_active) {
            return ['eligible' => false, 'reason' => 'El negocio está deshabilitado. Activa primero la organización.', 'paid_through' => null];
        }

        $status = $this->statuses->status($organization);
        // An administrative suspension is a separate restriction; this
        // reactivation workflow only covers expired manual subscriptions.
        if (! in_array($status, ['expired', 'past_due'], true)) {
            return ['eligible' => false, 'reason' => null, 'paid_through' => null];
        }

        if ($this->hasOutstandingBalance($organization->id)) {
            return ['eligible' => false, 'reason' => 'Hay cargos con saldo pendiente. Liquida o corrige esos cargos antes de reactivar.', 'paid_through' => null];
        }

        try {
            $paidThrough = $this->nextPaidThrough($subscription);
        } catch (ValidationException) {
            return ['eligible' => false, 'reason' => 'El periodo de esta suscripción no admite una reactivación manual.', 'paid_through' => null];
        }

        return ['eligible' => true, 'reason' => null, 'paid_through' => $paidThrough];
    }

    public function reactivate(Organization $organization, int $userId, string $reason): array
    {
        return $this->transaction->run($organization->id, function (Organization $lockedOrganization) use ($userId, $reason) {
            $actor = User::find($userId);
            abort_unless($actor && $actor->is_super_admin && $actor->is_active && ! $actor->activation_pending, 403);
            if (trim($reason) === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages(['reason' => 'Especifica un motivo de hasta 500 caracteres.']);
            }
            PermanentDemo::assertBillable($lockedOrganization->id);
            if (! $lockedOrganization->is_active || $this->hasOutstandingBalance($lockedOrganization->id)) {
                throw ValidationException::withMessages(['reactivation' => 'El negocio debe estar habilitado y sin saldo pendiente para reactivarlo.']);
            }

            $subscription = Subscription::where('organization_id', $lockedOrganization->id)
                ->where('is_current', true)->lockForUpdate()->first();
            if (! $subscription || $subscription->is_free_trial || $subscription->trial_subscription_id
                || $subscription->billing_mode !== 'manual') {
                throw ValidationException::withMessages(['reactivation' => 'Sólo se puede reactivar una suscripción manual vigente.']);
            }

            $lockedOrganization->setRelation('currentSubscription', $subscription);
            $previousStatus = $this->statuses->status($lockedOrganization);
            if (! in_array($previousStatus, ['expired', 'past_due'], true)) {
                throw ValidationException::withMessages(['reactivation' => 'La suscripción ya está activa o no admite reactivación manual.']);
            }

            // Persist contract instants in UTC; render only the audit note locally.
            $start = CarbonImmutable::now('UTC');
            $end = $this->periods->end($start, $subscription->billing_interval, $subscription->starts_at);
            $graceEndsAt = $end->addDays((int) config('acerca.billing_grace_days'));
            $timestamp = $start->setTimezone(config('acerca.timezone'))->format('Y-m-d H:i:s T');
            $auditNote = trim('Reactivación manual autorizada '.$timestamp.' por usuario #'.$userId.'. Motivo: '.$reason);
            $notes = trim((string) $subscription->notes);

            $before = SubscriptionStateChange::snapshot($subscription);

            $subscription->update([
                'status' => 'active',
                'paid_through' => $end,
                'renews_at' => $end,
                'grace_ends_at' => $graceEndsAt,
                'ends_at' => null,
                'cancel_at_period_end' => false,
                'cancel_requested_at' => null,
                'notes' => $notes === '' ? $auditNote : $notes."\n\n".$auditNote,
            ]);

            SubscriptionStateChange::create([
                'organization_id' => $lockedOrganization->id, 'subscription_id' => $subscription->id, 'user_id' => $userId,
                'from_status' => $previousStatus, 'to_status' => 'active',
                'metadata' => SubscriptionStateChange::evidence('administrative_reactivation', trim($reason), ['type' => 'subscription', 'id' => $subscription->id], $before, SubscriptionStateChange::snapshot($subscription), $start, $end),
            ]);

            return ['subscription' => $subscription->refresh(), 'paid_through' => $end];
        });
    }

    private function hasOutstandingBalance(int $organizationId): bool
    {
        return DB::table('charges')->where('charges.organization_id', $organizationId)
            ->where('charges.status', '!=', 'cancelled')
            ->whereRaw('charges.amount > COALESCE((SELECT SUM(payments.amount) FROM payments WHERE payments.charge_id = charges.id AND payments.organization_id = charges.organization_id), 0) + COALESCE((SELECT SUM(charge_adjustments.amount) FROM charge_adjustments WHERE charge_adjustments.charge_id = charges.id AND charge_adjustments.organization_id = charges.organization_id), 0)')
            ->exists();
    }

    private function nextPaidThrough(Subscription $subscription): CarbonImmutable
    {
        $start = CarbonImmutable::now('UTC');

        return $this->periods->end($start, $subscription->billing_interval, $subscription->starts_at);
    }
}
