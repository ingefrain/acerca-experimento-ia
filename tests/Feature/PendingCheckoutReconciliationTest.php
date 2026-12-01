<?php

namespace Tests\Feature;

use App\Models\BillingEvent;
use App\Models\BillingOperation;
use App\Models\Payment;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mockery;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class PendingCheckoutReconciliationTest extends TestCase
{
    use CreatesSaas { setUp as private setUpSaas; }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpSaas();
        config([
            'mercadopago.enabled' => true,
            'mercadopago.environment' => 'sandbox',
            'mercadopago.credential_type' => 'test',
            'mercadopago.account_id' => '1001',
            'mercadopago.access_token' => 'TEST-secret-batch-token',
            'mercadopago.sandbox_organization_ids' => [$this->a->id],
            'acerca.checkout_reconciliation' => [
                'enabled' => true,
                'min_age_minutes' => 5,
                'max_age_days' => 7,
                'batch_size' => 25,
            ],
        ]);
        Http::preventStrayRequests();
    }

    public function test_only_eligible_completed_operations_inside_the_window_are_selected(): void
    {
        [$eligible] = $this->checkout(completedAt: now()->subMinutes(5));
        $this->checkout(completedAt: now()->subMinutes(4));
        $this->checkout(completedAt: now()->subDays(8));
        $this->checkout(status: 'failed', completedAt: now()->subMinutes(10));
        $this->checkout(status: 'uncertain', completedAt: now()->subMinutes(10));
        $this->checkout(status: 'pending', completedAt: now()->subMinutes(10));
        $this->checkout(status: 'processing', completedAt: now()->subMinutes(10));
        $this->checkout(completedAt: now()->subMinutes(10), operationOverrides: ['provider_resource_id' => null]);
        [, $paid] = $this->checkout(completedAt: now()->subMinutes(10));
        $paid->update(['status' => 'paid']);
        [, $cancelled] = $this->checkout(completedAt: now()->subMinutes(10));
        $cancelled->update(['status' => 'cancelled']);
        $this->checkout(completedAt: now()->subMinutes(10), operationOverrides: ['provider_account_id' => '9999']);
        $this->fakeOrders([$eligible->id => $this->remote($eligible, status: 'created', detail: 'ready')]);

        $this->assertSame(0, Artisan::call('billing:reconcile-pending-checkouts'));
        $output = Artisan::output();

        $this->assertStringContainsString('candidates=1', $output);
        $this->assertStringContainsString('pending=1', $output);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('billing_events', 1);
        Http::assertSentCount(2);
    }

    public function test_created_order_stays_pending_and_is_rechecked_without_duplicate_audit_events(): void
    {
        [$operation, $charge] = $this->checkout(completedAt: now()->subMinutes(10));
        $this->fakeOrders([$operation->id => $this->remote($operation, status: 'created', detail: 'ready')]);

        Artisan::call('billing:reconcile-pending-checkouts');
        Artisan::call('billing:reconcile-pending-checkouts');

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(12900, $charge->fresh()->load('payments')->balanceCents());
        $this->assertDatabaseCount('billing_events', 1);
        $this->assertSame('not_accredited', BillingEvent::sole()->payload['result']);
        Http::assertSentCount(4);
    }

    public function test_checkout_kill_switch_does_not_disable_reconciliation_of_existing_orders(): void
    {
        config(['mercadopago.checkout_enabled' => false]);
        [$operation, $charge] = $this->checkout(completedAt: now()->subMinutes(10));
        $this->fakeOrders([$operation->id => $this->remote($operation)]);

        Artisan::call('billing:reconcile-pending-checkouts');

        $this->assertDatabaseHas('payments', ['charge_id' => $charge->id]);
        $this->assertSame('paid', $charge->fresh()->status);
        Http::assertSentCount(2);
    }

    public function test_production_batch_reconciles_allowlisted_live_order_with_checkout_disabled(): void
    {
        $this->productionMode();
        [$operation, $charge] = $this->checkout(completedAt: now()->subMinutes(10));
        $this->fakeOrders([$operation->id => $this->remote($operation)]);

        Artisan::call('billing:reconcile-pending-checkouts');
        $firstOutput = Artisan::output();
        Artisan::call('billing:reconcile-pending-checkouts');

        $this->assertStringContainsString('candidates=1', $firstOutput);
        $this->assertStringContainsString('candidates=0', Artisan::output());
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', [
            'charge_id' => $charge->id,
            'provider_environment' => 'production',
            'provider_account_id' => '2002',
        ]);
        $this->assertSame('paid', $charge->fresh()->status);
        Http::assertSentCount(2);
    }

    public function test_production_batch_ignores_legacy_allowlists_and_checkout_block_for_existing_order(): void
    {
        $this->productionMode();
        config([
            'mercadopago.production_organization_ids' => [],
            'mercadopago.sandbox_organization_ids' => [$this->b->id],
        ]);
        $this->a->forceFill(['mercadopago_checkout_blocked' => true])->save();
        [$operation, $charge] = $this->checkout(completedAt: now()->subMinutes(10));
        $this->fakeOrders([$operation->id => $this->remote($operation)]);

        Artisan::call('billing:reconcile-pending-checkouts');

        $this->assertStringContainsString('candidates=1', Artisan::output());
        $this->assertDatabaseHas('payments', ['charge_id' => $charge->id]);
        $this->assertSame('paid', $charge->fresh()->status);
        Http::assertSentCount(2);
    }

    public function test_sandbox_batch_still_requires_sandbox_allowlist(): void
    {
        config(['mercadopago.sandbox_organization_ids' => []]);
        $this->checkout(completedAt: now()->subMinutes(10));

        Artisan::call('billing:reconcile-pending-checkouts');

        $this->assertStringContainsString('candidates=0', Artisan::output());
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_transient_production_lookup_failure_is_safe_and_can_reconcile_later(): void
    {
        $this->productionMode();
        [$operation, $charge] = $this->checkout(completedAt: now()->subMinutes(10));
        Log::spy();
        Http::fake(function (Request $request) {
            if ($request->url() === 'https://api.mercadopago.com/users/me') {
                return Http::response(['id' => 2002, 'live_mode' => true]);
            }

            return Http::response([
                'error' => 'temporary_failure',
                'message' => 'Authorization Bearer APP_USR-must-not-leak buyer@example.test',
            ], 503);
        });

        Artisan::call('billing:reconcile-pending-checkouts');
        $firstOutput = Artisan::output();

        $this->assertStringContainsString('candidates=1', $firstOutput);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame('pending', $charge->fresh()->status);
        Log::shouldHaveReceived('warning')->once()->with(
            'billing.checkout_reconciliation_operation',
            Mockery::on(fn (array $context) => $context['operation_id'] === $operation->id
                && $context['code'] === 'provider_http_503'
                && ! str_contains(json_encode($context), 'APP_USR-')
                && ! str_contains(json_encode($context), 'buyer@example.test')),
        );

        $this->fakeOrders([$operation->id => $this->remote($operation)]);
        Artisan::call('billing:reconcile-pending-checkouts');

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('paid', $charge->fresh()->status);
    }

    public function test_accredited_manual_charge_is_applied_once_and_removed_from_future_batches(): void
    {
        [$operation, $charge] = $this->checkout(completedAt: now()->subMinutes(10));
        $subscription = $this->a->currentSubscription()->firstOrFail();
        $before = $subscription->attributesToArray();
        $this->fakeOrders([$operation->id => $this->remote($operation)]);

        Artisan::call('billing:reconcile-pending-checkouts');
        Artisan::call('billing:reconcile-pending-checkouts');

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertSame(0, $charge->fresh()->load('payments')->balanceCents());
        $this->assertSame($before, $subscription->fresh()->attributesToArray());
        $this->assertDatabaseCount('billing_events', 1);
        Http::assertSentCount(2);
    }

    public function test_accredited_contractual_charge_applies_coverage_once(): void
    {
        $this->travelTo('2026-10-20 12:00:00');
        $subscription = $this->a->currentSubscription()->firstOrFail();
        $subscription->update([
            'billing_mode' => 'manual',
            'amount' => '100.00',
            'status' => 'expired',
            'starts_at' => '2026-09-01T06:00:00Z',
            'paid_through' => '2026-10-01T06:00:00Z',
            'renews_at' => '2026-10-01T06:00:00Z',
            'grace_ends_at' => '2026-10-11T06:00:00Z',
        ]);
        [$operation, $charge] = $this->checkout('100.00', 'subscription', $subscription->id, now()->subMinutes(10));
        $this->fakeOrders([$operation->id => $this->remote($operation, '100.00')]);

        Artisan::call('billing:reconcile-pending-checkouts');
        Artisan::call('billing:reconcile-pending-checkouts');

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertSame('2026-11-05', $subscription->fresh()->paid_through->toDateString());
        $this->assertDatabaseCount('billing_events', 1);
    }

    public function test_one_failure_is_logged_safely_and_does_not_stop_the_batch(): void
    {
        [$bad] = $this->checkout(completedAt: now()->subMinutes(11));
        [$good] = $this->checkout(completedAt: now()->subMinutes(10));
        $badRemote = $this->remote($bad);
        $badRemote['total_amount'] = '999.00';
        Log::spy();
        $this->fakeOrders([
            $bad->id => $badRemote,
            $good->id => $this->remote($good),
        ]);

        Artisan::call('billing:reconcile-pending-checkouts');
        $output = Artisan::output();

        $this->assertStringContainsString('reconciled=1', $output);
        $this->assertStringContainsString('failed=1', $output);
        $this->assertDatabaseHas('payments', ['charge_id' => $good->charge_id]);
        $this->assertDatabaseMissing('payments', ['charge_id' => $bad->charge_id]);
        Log::shouldHaveReceived('warning')->once()->with(
            'billing.checkout_reconciliation_operation',
            Mockery::on(fn (array $context) => $context['operation_id'] === $bad->id
                && $context['code'] === 'amount_or_currency_mismatch'
                && ! str_contains(json_encode($context), 'TEST-secret-batch-token')),
        );
        Log::shouldHaveReceived('info')->once()->with(
            'billing.checkout_reconciliation_batch',
            Mockery::on(fn (array $context) => $context['candidates'] === 2
                && $context['reconciled'] === 1 && $context['failed'] === 1),
        );
    }

    public function test_batch_size_is_respected(): void
    {
        config(['acerca.checkout_reconciliation.batch_size' => 2]);
        [$first] = $this->checkout(completedAt: now()->subMinutes(12));
        [$second] = $this->checkout(completedAt: now()->subMinutes(11));
        [$third] = $this->checkout(completedAt: now()->subMinutes(10));
        $this->fakeOrders([
            $first->id => $this->remote($first, status: 'created', detail: 'ready'),
            $second->id => $this->remote($second, status: 'created', detail: 'ready'),
            $third->id => $this->remote($third, status: 'created', detail: 'ready'),
        ]);

        Artisan::call('billing:reconcile-pending-checkouts');

        $this->assertStringContainsString('candidates=2', Artisan::output());
        Http::assertSentCount(3);
    }

    public function test_charge_already_reconciled_by_webhook_is_not_a_candidate(): void
    {
        [$operation, $charge] = $this->checkout(completedAt: now()->subMinutes(10));
        Payment::create([
            'origin' => 'provider',
            'provider' => 'mercadopago',
            'provider_environment' => config('mercadopago.environment'),
            'provider_account_id' => (string) config('mercadopago.account_id'),
            'provider_payment_id' => 'PAY_WEBHOOK_ALREADY_APPLIED',
            'provider_status' => 'processed',
            'provider_updated_at' => now(),
            'organization_id' => $this->a->id,
            'charge_id' => $charge->id,
            'amount' => '129.00',
            'currency' => 'MXN',
            'paid_at' => now(),
            'payment_method' => 'card',
            'reference' => 'PAY_WEBHOOK_ALREADY_APPLIED',
            'concept' => $charge->concept,
            'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), // PostgreSQL UUID fixture, not a SHA-256 string.
        ]);
        $charge->update(['status' => 'paid']);

        Artisan::call('billing:reconcile-pending-checkouts');

        $this->assertStringContainsString('candidates=0', Artisan::output());
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('billing_operations', ['id' => $operation->id, 'status' => 'completed']);
        Http::assertNothingSent();
    }

    public function test_scheduler_runs_the_batch_every_five_minutes_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command ?? '', 'billing:reconcile-pending-checkouts'));

        $this->assertNotNull($event);
        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(10, $event->expiresAt);
    }

    public function test_disabled_reconciliation_performs_no_http_or_economic_changes(): void
    {
        config(['acerca.checkout_reconciliation.enabled' => false]);
        $this->checkout(completedAt: now()->subMinutes(10));

        Artisan::call('billing:reconcile-pending-checkouts');

        $this->assertStringContainsString('candidates=0', Artisan::output());
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('billing_events', 0);
        Http::assertNothingSent();
    }

    public function test_operation_from_another_environment_is_not_a_candidate(): void
    {
        config(['mercadopago.environment' => 'production']);
        $this->checkout(completedAt: now()->subMinutes(10), operationOverrides: ['provider_environment' => 'sandbox']);

        Artisan::call('billing:reconcile-pending-checkouts');

        $this->assertStringContainsString('candidates=0', Artisan::output());
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('billing_events', 0);
        Http::assertNothingSent();
    }

    private function checkout(
        string $amount = '129.00',
        string $kind = 'manual',
        ?int $subscriptionId = null,
        mixed $completedAt = null,
        string $status = 'completed',
        array $operationOverrides = [],
    ): array {
        $charge = $this->a->charges()->create([
            'subscription_id' => $subscriptionId,
            'kind' => $kind,
            'amount' => $amount,
            'currency' => 'MXN',
            'due_date' => now()->toDateString(),
            'status' => 'pending',
            'concept' => 'Checkout batch',
        ]);
        $id = (string) Str::uuid();
        $orderId = 'ORD_'.$id;
        $operation = BillingOperation::create(array_merge([
            'id' => $id,
            'organization_id' => $this->a->id,
            'charge_id' => $charge->id,
            'provider' => 'mercadopago',
            'provider_environment' => (string) config('mercadopago.environment'),
            'provider_account_id' => (string) config('mercadopago.account_id'),
            'kind' => BillingOperation::KIND_CREATE_CHECKOUT,
            'status' => $status,
            'idempotency_key' => hash('sha256', $id),
            'provider_resource_id' => $orderId,
            'request_data' => [
                'charge_id' => $charge->id,
                'organization_id' => $this->a->id,
                'amount_cents' => (int) round(((float) $amount) * 100),
                'currency' => 'MXN',
                'external_reference' => $id,
                'provider_result' => [
                    'id' => $orderId,
                    'status' => 'created',
                    'checkout_url' => 'https://sandbox.mercadopago.test/checkout/'.$id,
                ],
            ],
            'attempts' => 1,
            'completed_at' => $completedAt ?? now(),
        ], $operationOverrides));

        return [$operation, $charge];
    }

    private function remote(
        BillingOperation $operation,
        string $amount = '129.00',
        string $status = 'processed',
        string $detail = 'accredited',
    ): array {
        $payments = $status === 'processed' && $detail === 'accredited' ? [[
            'id' => 'PAY_'.str_replace('-', '', $operation->id),
            'status' => 'processed',
            'status_detail' => 'accredited',
            'amount' => $amount,
            'paid_amount' => $amount,
            'date_approved' => '2026-10-05T14:00:00Z',
            'date_last_updated' => '2026-10-05T14:00:00Z',
            'payment_method' => ['id' => 'visa', 'type' => 'credit_card', 'installments' => 1],
        ]] : [];

        return [
            'id' => $operation->provider_resource_id,
            'status' => $status,
            'status_detail' => $detail,
            'external_reference' => $operation->id,
            'total_amount' => $amount,
            'currency' => 'MXN',
            'user_id' => (string) config('mercadopago.account_id'),
            'live_mode' => config('mercadopago.environment') === 'production',
            'transactions' => ['payments' => $payments],
        ];
    }

    private function fakeOrders(array $ordersByOperation): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($ordersByOperation) {
            if ($request->url() === 'https://api.mercadopago.com/users/me') {
                return Http::response([
                    'id' => (int) config('mercadopago.account_id'),
                    'live_mode' => config('mercadopago.environment') === 'production',
                ]);
            }

            foreach ($ordersByOperation as $remote) {
                if (str_ends_with($request->url(), '/v1/orders/'.$remote['id'])) {
                    return Http::response($remote);
                }
            }

            return Http::response(['error' => 'unexpected_test_request'], 500);
        });
    }

    private function productionMode(): void
    {
        config([
            'mercadopago.environment' => 'production',
            'mercadopago.credential_type' => 'production',
            'mercadopago.account_id' => '2002',
            'mercadopago.access_token' => 'APP_USR-fake-production-token',
            'mercadopago.production_organization_ids' => [$this->a->id],
            'mercadopago.checkout_enabled' => false,
        ]);
    }
}
