<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Payment;
use App\Models\SubscriptionStateChange;
use App\Models\User;
use App\Services\ManualSubscriptionReactivationService;
use App\Services\SubscriptionStatusService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class ManualSubscriptionReactivationTest extends TestCase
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
        $this->travelTo(CarbonImmutable::parse('2026-11-07 08:00', config('acerca.timezone')));
        $this->expiredSubscription();
    }

    public function test_expired_manual_subscription_reactivates_one_contractual_period_without_billing_records(): void
    {
        $subscription = $this->a->currentSubscription;
        $beforeCharges = Charge::count();
        $beforePayments = Payment::count();

        $this->assertTrue(app(ManualSubscriptionReactivationService::class)->eligibility($this->a)['eligible']);
        $this->postJson(route('admin.subscriptions.reactivate', $this->a), [
            'reason' => 'Validación local de cobertura',
            'confirm' => 1,
        ])->assertRedirect();

        $subscription->refresh();
        $this->assertSame('active', app(SubscriptionStatusService::class)->status($this->a->fresh()));
        $this->assertSame('2026-12-08 08:00', $subscription->paid_through->setTimezone(config('acerca.timezone'))->format('Y-m-d H:i'));
        $this->assertTrue($subscription->paid_through->equalTo($subscription->renews_at));
        $this->assertSame($beforeCharges, Charge::count());
        $this->assertSame($beforePayments, Payment::count());
        $this->assertDatabaseHas('subscription_state_changes', [
            'organization_id' => $this->a->id,
            'subscription_id' => $subscription->id,
            'user_id' => $this->admin->id,
            'from_status' => 'expired',
            'to_status' => 'active',
        ]);
        $this->assertStringContainsString('Validación local de cobertura', $subscription->notes);

        $this->postJson(route('admin.subscriptions.reactivate', $this->a), [
            'reason' => 'Repetición',
            'confirm' => 1,
        ])->assertUnprocessable();
        $this->assertSame(1, SubscriptionStateChange::where('subscription_id', $subscription->id)->count());
        $this->assertSame('2026-12-08 08:00', $subscription->fresh()->paid_through->setTimezone(config('acerca.timezone'))->format('Y-m-d H:i'));
    }

    public function test_administratively_suspended_subscription_cannot_be_reactivated_by_expiry_workflow(): void
    {
        $subscription = $this->expiredSubscription(['status' => 'suspended']);
        $eligible = app(ManualSubscriptionReactivationService::class)->eligibility($this->a);

        $this->assertFalse($eligible['eligible']);
        $this->postJson(route('admin.subscriptions.reactivate', $this->a), [
            'reason' => 'No debe levantar una suspensión administrativa',
            'confirm' => 1,
        ])->assertUnprocessable();

        $this->assertSame('suspended', $subscription->fresh()->status);
        $this->assertDatabaseCount('subscription_state_changes', 0);
        $this->assertSame('2026-10-08 08:00', $subscription->fresh()->paid_through->setTimezone(config('acerca.timezone'))->format('Y-m-d H:i'));
    }

    public function test_open_or_partially_paid_charge_blocks_reactivation(): void
    {
        $subscription = $this->a->currentSubscription;
        $charge = Charge::create([
            'organization_id' => $this->a->id,
            'subscription_id' => $subscription->id,
            'kind' => 'manual',
            'amount' => '100.00',
            'currency' => 'MXN',
            'due_date' => '2026-11-07',
            'status' => 'pending',
            'concept' => 'Cargo de prueba de reactivación',
        ]);
        $charge->payments()->create([
            'organization_id' => $this->a->id,
            'subscription_id' => $subscription->id,
            'amount' => '25.00',
            'currency' => 'MXN',
            'paid_at' => '2026-11-07 08:00:00',
            'payment_method' => 'cash',
            'concept' => 'Abono de prueba',
            'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        $this->assertFalse(app(ManualSubscriptionReactivationService::class)->eligibility($this->a)['eligible']);
        $this->postJson(route('admin.subscriptions.reactivate', $this->a), [
            'reason' => 'Debe bloquearse por saldo pendiente',
            'confirm' => 1,
        ])->assertUnprocessable();
        $this->assertSame('expired', $subscription->fresh()->status);
        $this->assertSame(1, Charge::count());
        $this->assertSame(1, Payment::count());
        $this->assertDatabaseCount('subscription_state_changes', 0);
    }

    private function expiredSubscription(array $overrides = []): \App\Models\Subscription
    {
        $subscription = $this->a->currentSubscription;
        $subscription->update(array_merge([
            'billing_mode' => 'manual',
            'billing_interval' => 'monthly',
            'status' => 'expired',
            'starts_at' => CarbonImmutable::parse('2026-09-08 08:00', config('acerca.timezone'))->utc(),
            'renews_at' => CarbonImmutable::parse('2026-10-08 08:00', config('acerca.timezone'))->utc(),
            'paid_through' => CarbonImmutable::parse('2026-10-08 08:00', config('acerca.timezone'))->utc(),
            'grace_ends_at' => CarbonImmutable::parse('2026-10-18 08:00', config('acerca.timezone'))->utc(),
        ], $overrides));

        $this->a->unsetRelation('currentSubscription');

        return $subscription;
    }
}
