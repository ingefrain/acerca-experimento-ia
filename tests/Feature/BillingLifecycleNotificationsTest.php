<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\User;
use App\Notifications\BillingLifecycleNotification;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class BillingLifecycleNotificationsTest extends TestCase
{
    use CreatesSaas { setUp as private setUpSaas; }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpSaas();
        config(['notifications.email_enabled' => true, 'notifications.internal_enabled' => false,
            'notifications.telegram.enabled' => false, 'notifications.queue_connection' => 'database', 'mail.default' => 'array']);
        Notification::fake();
    }

    public function test_past_due_notice_is_sent_once_across_repeated_runs(): void
    {
        $this->pastDue(now()->subHour(), now()->addDays(10)->subHour());

        $this->runLifecycle();
        $this->runLifecycle();

        $this->assertMilestoneSent('past_due', 1);
        $this->assertLifecycleClaims(1);
    }

    public function test_midpoint_notice_waits_for_dynamic_half_of_grace_and_is_sent_once(): void
    {
        $start = now()->toImmutable();
        $this->pastDue($start, $start->addDays(10));
        $this->runLifecycle();
        $this->travelTo($start->addDays(4)->addHours(23));
        $this->runLifecycle();
        $this->assertMilestoneSent('grace_midpoint', 0);

        $this->travelTo($start->addDays(5)->addMinute());
        $this->runLifecycle();
        $this->runLifecycle();
        $this->assertMilestoneSent('grace_midpoint', 1);
    }

    public function test_last_warning_is_sent_inside_window_but_not_before_it(): void
    {
        $start = now()->toImmutable();
        $this->pastDue($start, $start->addDays(10));
        $this->travelTo($start->addDays(8)->addHours(23));
        $this->runLifecycle();
        $this->assertMilestoneSent('last_warning', 0);

        $this->travelTo($start->addDays(9)->addMinute());
        $this->runLifecycle();
        $this->assertMilestoneSent('last_warning', 1);
    }

    public function test_late_scheduler_sends_only_expiration_not_missed_grace_warnings(): void
    {
        $start = now()->subDays(11);
        $this->pastDue($start, $start->addDays(10));

        $this->runLifecycle();

        $this->assertMilestoneSent('expired', 1);
        $this->assertMilestoneSent('past_due', 0);
        $this->assertMilestoneSent('grace_midpoint', 0);
        $this->assertMilestoneSent('last_warning', 0);
        $this->runLifecycle();
        $this->assertMilestoneSent('expired', 1);
    }

    public function test_payment_during_grace_stops_future_warnings_and_sends_one_reactivation(): void
    {
        $this->pastDue(now()->subDay(), now()->addDays(9));
        $this->runLifecycle();
        [$charge, $fields, $admin] = $this->contractPaymentFixture();

        app(BillingService::class)->pay($charge, $fields, $admin->id);
        app(BillingService::class)->pay($charge->fresh(), $fields, $admin->id);
        $this->travel(9)->days();
        $this->runLifecycle();

        $this->assertMilestoneSent('reactivated', 1);
        $this->assertMilestoneSent('grace_midpoint', 0);
        $this->assertMilestoneSent('last_warning', 0);
        $this->assertMilestoneSent('expired', 0);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_payment_after_expiration_sends_reactivation_once_with_new_coverage(): void
    {
        $this->pastDue(now()->subDays(11), now()->subDay());
        [$charge, $fields, $admin] = $this->contractPaymentFixture();

        app(BillingService::class)->pay($charge, $fields, $admin->id);
        app(BillingService::class)->pay($charge->fresh(), $fields, $admin->id);

        $this->assertMilestoneSent('reactivated', 1);
        Notification::assertSentTo($this->client, BillingLifecycleNotification::class, fn ($notification) => $notification->milestone === 'reactivated'
            && str_contains(implode(' ', $notification->content['lines']), 'Servicio activo hasta'));
    }

    public function test_partial_payment_reports_remaining_contract_balance_without_reactivation(): void
    {
        $this->pastDue(now()->subDay(), now()->addDays(9));
        $subscription = $this->subscription();
        $subscription->update(['amount' => '349.00']);
        $charge = $this->contractCharge('349.00');
        app(BillingService::class)->pay($charge, $this->paymentFields('100.00'), User::factory()->superAdmin()->create()->id);

        $this->runLifecycle();

        $this->assertMilestoneSent('reactivated', 0);
        Notification::assertSentTo($this->client, BillingLifecycleNotification::class, fn ($notification) => $notification->milestone === 'past_due'
            && str_contains(implode(' ', $notification->content['lines']), '$249.00 MXN')
            && str_contains(implode(' ', $notification->content['lines']), 'completamente pagado'));
    }

    public function test_extraordinary_charge_does_not_start_subscription_lifecycle(): void
    {
        $this->subscription()->update(['paid_through' => now()->addMonth(), 'renews_at' => now()->addMonth(), 'grace_ends_at' => now()->addMonth()->addDays(10)]);
        $this->a->charges()->create(['kind' => 'manual', 'amount' => '250.00', 'due_date' => now()->subDay(), 'concept' => 'Placa NFC']);

        $this->runLifecycle();

        Notification::assertNothingSent();
        $this->assertLifecycleClaims(0);
    }

    public function test_cancelled_suspended_and_missing_contracts_receive_no_commercial_dunning(): void
    {
        $this->pastDue(now()->subDay(), now()->addDays(9));
        $this->subscription()->update(['cancel_at_period_end' => true]);
        $this->runLifecycle();
        $this->subscription()->update(['cancel_at_period_end' => false, 'status' => 'suspended']);
        $this->runLifecycle();
        $this->subscription()->update(['is_current' => false]);
        $this->runLifecycle();

        Notification::assertNothingSent();
        $this->assertLifecycleClaims(0);
    }

    public function test_only_active_organization_admins_receive_their_tenant_notice(): void
    {
        $viewer = User::factory()->create();
        $foreignAdmin = User::factory()->create();
        $inactiveAdmin = User::factory()->create(['is_active' => false]);
        $this->a->users()->attach($viewer, ['role' => 'organization_viewer', 'is_active' => true]);
        $this->a->users()->attach($inactiveAdmin, ['role' => 'organization_admin', 'is_active' => true]);
        $this->b->users()->attach($foreignAdmin, ['role' => 'organization_admin', 'is_active' => true]);
        $this->pastDue(now()->subHour(), now()->addDays(10)->subHour());

        $this->runLifecycle();

        $this->assertMilestoneSent('past_due', 1);
        Notification::assertNotSentTo([$viewer, $foreignAdmin, $inactiveAdmin], BillingLifecycleNotification::class);
    }

    public function test_trial_uses_separate_notice_and_never_grace_messages(): void
    {
        $this->subscription()->update(['status' => 'trial', 'paid_through' => null, 'grace_ends_at' => null,
            'trial_ends_at' => now()->addDays(3), 'renews_at' => now()->addDays(3)]);
        $this->runLifecycle();
        $this->assertMilestoneSent('trial_ending', 1);
        $this->travel(4)->days();
        $this->runLifecycle();
        $this->assertMilestoneSent('trial_expired', 1);
        $this->assertMilestoneSent('past_due', 0);
        $this->assertMilestoneSent('grace_midpoint', 0);
        $this->assertMilestoneSent('last_warning', 0);
    }

    private function pastDue($paidThrough, $graceEnds): void
    {
        $this->subscription()->update(['status' => 'active', 'paid_through' => $paidThrough,
            'renews_at' => $paidThrough, 'grace_ends_at' => $graceEnds, 'trial_ends_at' => null,
            'ends_at' => null, 'cancel_at_period_end' => false]);
    }

    private function runLifecycle(): void
    {
        $this->artisan('notifications:subscriptions')->assertSuccessful();
    }

    private function assertMilestoneSent(string $milestone, int $times): void
    {
        $this->assertCount($times, Notification::sent($this->client, BillingLifecycleNotification::class)
            ->filter(fn ($notification) => $notification->milestone === $milestone));
    }

    private function assertLifecycleClaims(int $count): void
    {
        $this->assertSame($count, $this->client->notifications()->where('data', 'like', '%billing_lifecycle%')->count());
    }

    private function subscription()
    {
        return $this->a->currentSubscription()->firstOrFail();
    }

    private function contractPaymentFixture(): array
    {
        $this->subscription()->update(['amount' => '100.00']);
        $charge = $this->contractCharge('100.00');

        return [$charge, $this->paymentFields('100.00'), User::factory()->superAdmin()->create()];
    }

    private function contractCharge(string $amount): Charge
    {
        return $this->a->charges()->create(['kind' => 'subscription', 'subscription_id' => $this->subscription()->id,
            'amount' => $amount, 'currency' => 'MXN', 'due_date' => now()->toDateString(), 'concept' => 'Mensualidad contractual']);
    }

    private function paymentFields(string $amount): array
    {
        return ['amount' => $amount, 'paid_at' => now(config('acerca.timezone'))->toDateTimeString(), 'payment_method' => 'transfer',
            'reference' => 'LIFE-'.Str::random(6), 'concept' => 'Pago contractual', 'notes' => null,
            'idempotency_key' => (string) Str::uuid()];
    }
}
