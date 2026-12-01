<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\User;
use App\Services\BillingService;
use App\Services\ClientOperationsQuery;
use App\Services\ContractualCoverageService;
use App\Services\CoveragePeriodCalculator;
use App\Services\ManualPaymentApplicationService;
use App\Services\SubscriptionStatusService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class ManualContractualPaymentTest extends TestCase
{
    use CreatesSaas {
        setUp as private setUpSaas;
    }
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        $this->setUpSaas();
        $this->admin = User::factory()->superAdmin()->create();
        $this->actingAs($this->admin);
    }

    public function test_partial_payments_apply_contractual_coverage_only_on_settlement_and_only_once(): void
    {
        $subscription = $this->a->currentSubscription;
        $subscription->update(['amount' => '300.00', 'paid_through' => now()->addDays(20), 'renews_at' => now()->addDays(20),
            'grace_ends_at' => now()->addDays(30)]);
        $originalCoverage = $subscription->paid_through;
        $charge = $this->contractualCharge('300.00');

        $first = $this->pay($charge, '100.00');
        $this->assertSame(20000, $first->balanceCents);
        $this->assertSame('pending', $charge->fresh()->status);
        $this->assertTrue($originalCoverage->equalTo($subscription->fresh()->paid_through));

        $second = $this->pay($charge, '100.00');
        $this->assertSame(10000, $second->balanceCents);
        $this->assertTrue($originalCoverage->equalTo($subscription->fresh()->paid_through));

        $finalData = $this->paymentData('100.00');
        $final = app(ManualPaymentApplicationService::class)->registerAndApply($charge, $finalData, $this->admin->id);
        $this->assertSame(0, $final->balanceCents);
        $this->assertTrue($final->coverage?->applied);
        $this->assertFalse($final->coverage?->alreadyApplied);
        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertNotNull($charge->fresh()->period_start);
        $this->assertNotNull($charge->fresh()->period_end);
        $coveredThrough = $subscription->fresh()->paid_through;

        $replayed = app(ManualPaymentApplicationService::class)->registerAndApply($charge, $finalData, $this->admin->id);
        $this->assertDatabaseCount('payments', 3);
        $this->assertTrue($coveredThrough->equalTo($subscription->fresh()->paid_through));
        $this->assertTrue($coveredThrough->equalTo($replayed->coveredThrough));

        $reconciled = app(ContractualCoverageService::class)->apply(
            $subscription->fresh(), $charge->fresh(), $final->payment->paid_at,
            $charge->fresh()->period_start, $charge->fresh()->period_end,
        );
        $this->assertFalse($reconciled->applied);
        $this->assertTrue($reconciled->alreadyApplied);
        $this->assertTrue($coveredThrough->equalTo($subscription->fresh()->paid_through));
    }

    public function test_non_contractual_charge_never_changes_subscription(): void
    {
        $subscription = $this->a->currentSubscription;
        $before = $subscription->attributesToArray();
        $charge = app(BillingService::class)->charge($this->a, ['kind' => 'manual', 'subscription_id' => $subscription->id,
            'amount' => '100.00', 'due_date' => now()->toDateString(), 'concept' => 'Placa NFC']);

        $result = $this->pay($charge, '100.00');

        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertNull($result->coveredThrough);
        $this->assertSame($before, $subscription->fresh()->attributesToArray());
    }

    public function test_early_renewal_starts_after_current_coverage_not_at_payment_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-02-15 08:00', config('acerca.timezone')));
        $subscription = $this->a->currentSubscription;
        $subscription->update(['starts_at' => '2026-01-31 06:00:00+00', 'paid_through' => '2026-02-28 06:00:00+00',
            'renews_at' => '2026-02-28 06:00:00+00', 'grace_ends_at' => '2026-03-10 06:00:00+00']);
        $charge = $this->contractualCharge('100.00');

        $this->pay($charge, '100.00', '2026-02-15');

        $this->assertSame('2026-02-28', $charge->fresh()->period_start->setTimezone(config('acerca.timezone'))->toDateString());
        $this->assertSame('2026-03-31', $charge->fresh()->period_end->setTimezone(config('acerca.timezone'))->toDateString());
        $this->assertSame('2026-04-10', $subscription->fresh()->grace_ends_at->setTimezone(config('acerca.timezone'))->toDateString());
    }

    public function test_expired_reactivation_starts_on_the_payment_that_settles_the_charge(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 08:00', config('acerca.timezone')));
        $subscription = $this->a->currentSubscription;
        $subscription->update(['starts_at' => '2026-09-01 06:00:00+00', 'status' => 'expired',
            'paid_through' => '2026-10-01 06:00:00+00', 'renews_at' => '2026-10-01 06:00:00+00',
            'grace_ends_at' => '2026-10-11 06:00:00+00']);
        $charge = $this->contractualCharge('100.00');

        $this->pay($charge, '40.00', '2026-10-05');
        $this->pay($charge, '60.00', '2026-10-20');

        $charge->refresh();
        $subscription->refresh();
        $this->assertSame('2026-10-20', $charge->period_start->setTimezone(config('acerca.timezone'))->toDateString());
        $this->assertSame('2026-11-20', $charge->period_end->setTimezone(config('acerca.timezone'))->toDateString());
        $this->assertSame('2026-11-20', $subscription->paid_through->setTimezone(config('acerca.timezone'))->toDateString());
        $this->assertSame('2026-11-30', $subscription->grace_ends_at->setTimezone(config('acerca.timezone'))->toDateString());
        $this->assertSame('active', app(SubscriptionStatusService::class)->status($this->a->fresh()));
        $this->assertDatabaseHas('subscription_state_changes', ['subscription_id' => $subscription->id, 'from_status' => 'expired', 'to_status' => 'active']);
        $this->assertDatabaseCount('subscription_state_changes', 1);
    }

    public function test_calendar_rule_preserves_month_end_and_leap_anchor(): void
    {
        $calculator = app(CoveragePeriodCalculator::class);
        $timezone = config('acerca.timezone');
        $jan31 = CarbonImmutable::parse('2026-01-31', $timezone);

        $february = $calculator->end($jan31, 'monthly', $jan31);
        $this->assertSame('2026-02-28', $february->toDateString());
        $this->assertSame('2026-03-31', $calculator->end($february, 'monthly', $jan31)->toDateString());
        $this->assertSame('2026-04-30', $calculator->end(CarbonImmutable::parse('2026-03-31', $timezone), 'monthly', $jan31)->toDateString());

        $leapAnchor = CarbonImmutable::parse('2024-02-29', $timezone);
        $this->assertSame('2026-02-28', $calculator->end(CarbonImmutable::parse('2025-02-28', $timezone), 'yearly', $leapAnchor)->toDateString());
        $this->assertSame('2028-02-29', $calculator->end(CarbonImmutable::parse('2027-02-28', $timezone), 'yearly', $leapAnchor)->toDateString());
    }

    public function test_manual_paid_coverage_moves_from_active_to_grace_to_expired_in_php_and_sql(): void
    {
        $subscription = $this->a->currentSubscription;
        $subscription->update(['paid_through' => now()->addDay(), 'renews_at' => now()->addDay(),
            'grace_ends_at' => now()->addDays(11), 'status' => 'active']);

        $this->assertEffectiveStatus('active');
        $this->travel(2)->days();
        $this->assertEffectiveStatus('past_due');
        $this->travel(10)->days();
        $this->assertEffectiveStatus('expired');
    }

    public function test_midnight_expiry_boundaries_match_in_php_and_sql(): void
    {
        $edge = CarbonImmutable::parse('2028-02-29 00:00:00', 'America/Mexico_City')->utc();
        $this->a->currentSubscription->update(['starts_at' => $edge->subMonth(),
            'paid_through' => $edge, 'renews_at' => $edge, 'grace_ends_at' => $edge->addDays(10), 'status' => 'active']);
        foreach ([-1 => 'active', 0 => 'past_due', 1 => 'past_due'] as $seconds => $status) {
            $this->travelTo($edge->addSeconds($seconds));
            $this->assertEffectiveStatus($status);
        }
        $this->travelTo($edge->addDays(10));
        $this->assertEffectiveStatus('expired');
    }

    public function test_contractual_payment_rejects_cross_tenant_subscription(): void
    {
        $charge = Charge::create(['organization_id' => $this->a->id, 'subscription_id' => $this->b->currentSubscription->id,
            'kind' => 'subscription', 'amount' => '100.00', 'currency' => 'MXN', 'due_date' => now()->toDateString(),
            'status' => 'pending', 'concept' => 'Cargo manipulado']);

        try {
            $this->pay($charge, '100.00');
            $this->fail('El cargo de otra organización debe rechazarse.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('charge', $error->errors());
        }
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_payment_confirmation_does_not_claim_suspended_subscription_is_active(): void
    {
        $subscription = $this->a->currentSubscription;
        $subscription->update(['status' => 'suspended']);
        $charge = $this->contractualCharge('100.00');
        $this->post(route('admin.payments.store', $charge), $this->paymentData('100.00'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'Cobertura contractual hasta')
                && str_contains($message, 'La suspensión administrativa permanece vigente.')
                && !str_contains($message, 'Suscripción activa'));
        $this->assertSame('suspended', $subscription->fresh()->status);
        $this->assertDatabaseCount('payments', 1);
    }

    private function contractualCharge(string $amount): Charge
    {
        return app(BillingService::class)->charge($this->a, ['kind' => 'subscription',
            'subscription_id' => $this->a->currentSubscription->id, 'amount' => $amount,
            'due_date' => now(config('acerca.timezone'))->toDateString(), 'concept' => 'Mensualidad']);
    }

    private function pay(Charge $charge, string $amount, ?string $date = null)
    {
        return app(ManualPaymentApplicationService::class)->registerAndApply($charge, $this->paymentData($amount, $date), $this->admin->id);
    }

    private function paymentData(string $amount, ?string $date = null): array
    {
        return ['amount' => $amount, 'paid_at' => $date ?? now(config('acerca.timezone'))->toDateString(),
            'payment_method' => 'transfer', 'reference' => 'REF-'.Str::random(8), 'concept' => 'Abono',
            'idempotency_key' => (string) Str::uuid()];
    }

    private function assertEffectiveStatus(string $expected): void
    {
        $this->assertSame($expected, app(SubscriptionStatusService::class)->status($this->a->fresh()));
        $this->assertSame($expected, app(ClientOperationsQuery::class)->commercial()->findOrFail($this->a->id)->effective_status);
    }
}
