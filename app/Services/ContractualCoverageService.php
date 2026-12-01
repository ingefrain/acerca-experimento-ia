<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Subscription;
use App\Models\SubscriptionStateChange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContractualCoverageService
{
    public function __construct(
        private CoveragePeriodCalculator $periods,
        private SubscriptionStatusService $statuses,
    ) {}

    public function periodEnd(Subscription $subscription, CarbonImmutable $start): CarbonImmutable
    {
        return $this->periods->end($start, $subscription->billing_interval, $subscription->starts_at);
    }

    public function apply(
        Subscription $subscription,
        Charge $charge,
        CarbonImmutable $effectiveAt,
        ?CarbonImmutable $authoritativeStart = null,
        ?CarbonImmutable $authoritativeEnd = null,
        ?int $userId = null,
    ): ContractualCoverageResult {
        return DB::transaction(fn () => $this->applyLocked(
            $subscription,
            $charge,
            $effectiveAt,
            $authoritativeStart,
            $authoritativeEnd,
            $userId,
        ), 3);
    }

    private function applyLocked(
        Subscription $subscription,
        Charge $charge,
        CarbonImmutable $effectiveAt,
        ?CarbonImmutable $authoritativeStart,
        ?CarbonImmutable $authoritativeEnd,
        ?int $userId,
    ): ContractualCoverageResult {
        $subscription = Subscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
        $charge = Charge::whereKey($charge->id)->lockForUpdate()->with('payments')->firstOrFail();
        $this->validate($subscription, $charge, $authoritativeStart, $authoritativeEnd);

        $organization = $subscription->organization()->with('currentSubscription')->firstOrFail();
        $previousStatus = $this->statuses->status($organization);
        $hadPaidCoverage = $subscription->paid_through !== null;
        [$start, $end] = $this->period($subscription, $effectiveAt, $authoritativeStart, $authoritativeEnd, $previousStatus);
        $graceEndsAt = $end->addDays((int) config('acerca.billing_grace_days'));

        if ($charge->period_start && (! $charge->period_start->eq($start) || ! $charge->period_end?->eq($end))) {
            throw ValidationException::withMessages(['charge' => 'El ciclo contractual materializado no coincide con el periodo validado.']);
        }
        if ($subscription->paid_through && $subscription->paid_through->gte($end)) {
            return $this->result(false, true, false, false, $previousStatus, $subscription, $start, $end, $graceEndsAt);
        }

        if (! $charge->period_start) {
            $charge->update(['period_start' => $start, 'period_end' => $end]);
        }
        $reactivated = $hadPaidCoverage && in_array($previousStatus, ['past_due', 'expired'], true)
            && $subscription->status !== 'suspended';
        $to = $subscription->status === 'suspended' ? 'suspended' : 'active';
        $before = SubscriptionStateChange::snapshot($subscription);
        $recordTransition = $reactivated || $subscription->status !== $to;
        $subscription->update([
            'status' => $to,
            'starts_at' => $reactivated && $authoritativeStart === null ? $start : $subscription->starts_at,
            'paid_through' => $end,
            'renews_at' => $end,
            'grace_ends_at' => $graceEndsAt,
            'ends_at' => $subscription->cancel_at_period_end ? $end : null,
        ]);
        $subscription->refresh();
        if ($recordTransition) {
            $grant = $charge->adjustments()->where('grants_coverage', true)->latest('id')->first();
            SubscriptionStateChange::create(['organization_id' => $subscription->organization_id, 'subscription_id' => $subscription->id, 'user_id' => $userId,
                'from_status' => $reactivated ? $previousStatus : $before['status'], 'to_status' => $to,
                'metadata' => SubscriptionStateChange::evidence($grant ? 'waiver_coverage' : 'contractual_payment', $grant?->reason ?? 'Liquidación de cargo contractual',
                    ['type' => 'charge', 'id' => $charge->id, 'payment_ids' => $charge->payments()->pluck('id')->all(), 'adjustment_ids' => $charge->adjustments()->pluck('id')->all()],
                    $before, SubscriptionStateChange::snapshot($subscription), $start, $end)]);
        }

        return $this->result(true, false, $hadPaidCoverage, $reactivated, $previousStatus, $subscription, $start, $end, $graceEndsAt);
    }

    private function validate(Subscription $subscription, Charge $charge, ?CarbonImmutable $start, ?CarbonImmutable $end): void
    {
        if (! $subscription->is_current || $charge->kind !== 'subscription' || $charge->subscription_id !== $subscription->id
            || $charge->organization_id !== $subscription->organization_id) {
            throw ValidationException::withMessages(['charge' => 'El cargo no representa un ciclo contractual vigente de esta organización.']);
        }
        if ($charge->status === 'cancelled' || $charge->currency !== $subscription->currency
            || Money::cents($charge->amount) !== $charge->contractualCents($subscription)
            || $charge->balanceCents() !== 0) {
            throw ValidationException::withMessages(['charge' => 'El cargo contractual debe estar liquidado y coincidir con el contrato.']);
        }
        if (($start === null) !== ($end === null) || ($charge->period_start === null) !== ($charge->period_end === null)) {
            throw ValidationException::withMessages(['charge' => 'El periodo contractual está incompleto.']);
        }
    }

    private function period(Subscription $subscription, CarbonImmutable $effectiveAt, ?CarbonImmutable $start, ?CarbonImmutable $end, string $status): array
    {
        if ($start && $end) {
            $expected = $this->periods->end($start, $subscription->billing_interval, $subscription->starts_at);
            if (! $expected->eq($end) || ! $end->gt($start)) {
                throw ValidationException::withMessages(['charge' => 'El periodo contractual validado no coincide con el calendario de la suscripción.']);
            }

            return [$start, $end];
        }

        $boundary = $subscription->paid_through ?? $subscription->trial_ends_at ?? $subscription->renews_at;
        $expired = in_array($status, ['expired', 'cancelled'], true) || ! $boundary;
        $periodStart = $expired ? $effectiveAt : $boundary;
        $anchor = $expired ? $effectiveAt : $subscription->starts_at;

        return [$periodStart, $this->periods->end($periodStart, $subscription->billing_interval, $anchor)];
    }

    private function result(bool $applied, bool $already, bool $extended, bool $reactivated, string $previous,
        Subscription $subscription, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $grace): ContractualCoverageResult
    {
        $organization = $subscription->organization()->with('currentSubscription')->firstOrFail();

        return new ContractualCoverageResult($applied, $already, $extended, $reactivated, $previous,
            $this->statuses->status($organization), $start, $end, $grace);
    }
}
