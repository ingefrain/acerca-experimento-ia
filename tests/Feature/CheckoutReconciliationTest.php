<?php

namespace Tests\Feature;

use App\Billing\BillingFailure;
use App\Billing\CheckoutOrderReconciliationService;
use App\Models\BillingEvent;
use App\Models\BillingOperation;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class CheckoutReconciliationTest extends TestCase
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
            'mercadopago.access_token' => 'TEST-secret-reconciliation-token',
            'mercadopago.sandbox_organization_ids' => [$this->a->id],
        ]);
        Http::preventStrayRequests();
    }

    public function test_accredited_order_reconciles_once_and_records_internal_audit_without_contract_change(): void
    {
        [$operation, $charge] = $this->checkout();
        $subscription = $this->a->currentSubscription()->firstOrFail();
        $subscriptionBefore = $subscription->attributesToArray();
        $this->fakeOrder($operation, $this->remote($operation));

        $first = app(CheckoutOrderReconciliationService::class)->reconcile($operation);
        $second = app(CheckoutOrderReconciliationService::class)->reconcile($operation->fresh());

        $this->assertSame('reconciled', $first->outcome);
        $this->assertSame('already_reconciled', $second->outcome);
        $this->assertSame($first->payment->id, $second->payment->id);
        $this->assertSame('2026-10-05T14:00:00+00:00', $first->payment->paid_at->toIso8601String());
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(0, $charge->fresh()->load('payments')->balanceCents());
        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertSame($subscriptionBefore, $subscription->fresh()->attributesToArray());
        $event = BillingEvent::sole();
        $this->assertSame('local.reconcile_checkout', $event->action);
        $this->assertSame('internal_reconciliation', $event->payload['origin']);
        $this->assertSame('reconciled', $event->payload['result']);
        $this->assertNull($event->provider_event_id);
    }

    public function test_sandbox_order_with_null_live_mode_uses_remaining_correlations(): void
    {
        [$operation] = $this->checkout();
        $remote = $this->remote($operation);
        $remote['live_mode'] = null;
        $this->fakeOrder($operation, $remote);

        $result = app(CheckoutOrderReconciliationService::class)->reconcile($operation);

        $this->assertSame('reconciled', $result->outcome);
        $this->assertDatabaseHas('payments', [
            'provider_environment' => 'sandbox',
            'provider_account_id' => '1001',
        ]);
    }

    #[DataProvider('correlationFailures')]
    public function test_remote_correlation_failures_never_create_payment(array $override, string $expected): void
    {
        [$operation] = $this->checkout();
        $this->fakeOrder($operation, array_replace($this->remote($operation), $override));

        $this->expectBillingFailure($expected, fn () => app(CheckoutOrderReconciliationService::class)->reconcile($operation));

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('billing_events', 0);
    }

    public static function correlationFailures(): array
    {
        return [
            'amount' => [['total_amount' => '130.00'], 'amount_or_currency_mismatch'],
            'currency' => [['currency' => 'USD'], 'amount_or_currency_mismatch'],
            'account' => [['user_id' => '9999'], 'provider_account_mismatch'],
            'external reference' => [['external_reference' => (string) Str::uuid()], 'unknown_checkout_reference'],
        ];
    }

    #[DataProvider('nonAccreditedStatuses')]
    public function test_non_accredited_order_states_are_audited_without_payment(string $status, string $detail): void
    {
        [$operation, $charge] = $this->checkout();
        $remote = $this->remote($operation);
        $remote['status'] = $status;
        $remote['status_detail'] = $detail;
        $remote['transactions']['payments'] = [];
        $this->fakeOrder($operation, $remote);

        $result = app(CheckoutOrderReconciliationService::class)->reconcile($operation);

        $this->assertSame('not_accredited', $result->outcome);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(12900, $charge->fresh()->balanceCents());
        $this->assertSame('not_accredited', BillingEvent::sole()->payload['result']);
    }

    public static function nonAccreditedStatuses(): array
    {
        return [
            'created' => ['created', 'ready'],
            'expired' => ['expired', 'expired'],
        ];
    }

    public function test_multiple_accredited_payments_are_ambiguous_and_never_applied(): void
    {
        [$operation] = $this->checkout();
        $remote = $this->remote($operation);
        $duplicate = $remote['transactions']['payments'][0];
        $duplicate['id'] = 'PAY_SECOND';
        $remote['transactions']['payments'][] = $duplicate;
        $this->fakeOrder($operation, $remote);

        $this->expectBillingFailure('ambiguous_checkout_payments', fn () => app(CheckoutOrderReconciliationService::class)->reconcile($operation));
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_order_last_updated_date_is_used_when_payment_has_no_temporal_fields(): void
    {
        [$operation] = $this->checkout();
        $remote = $this->remote($operation);
        unset($remote['transactions']['payments'][0]['date_approved']);
        unset($remote['transactions']['payments'][0]['date_last_updated']);
        $remote['last_updated_date'] = '2026-10-06T08:09:10.123Z';
        $this->fakeOrder($operation, $remote);

        $result = app(CheckoutOrderReconciliationService::class)->reconcile($operation);

        $this->assertSame('2026-10-06T08:09:10+00:00', $result->payment->paid_at->toIso8601String());
        $this->assertSame('2026-10-06T08:09:10+00:00', $result->payment->provider_updated_at->toIso8601String());
    }

    public function test_missing_provider_dates_fail_closed(): void
    {
        [$operation] = $this->checkout();
        $remote = $this->remote($operation);
        foreach (['date_approved', 'date_last_updated', 'date_updated', 'date_created'] as $field) {
            unset($remote['transactions']['payments'][0][$field]);
        }
        unset($remote['last_updated_date']);
        $this->fakeOrder($operation, $remote);

        $this->expectBillingFailure('provider_date_missing', fn () => app(CheckoutOrderReconciliationService::class)->reconcile($operation));

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_invalid_provider_date_fails_closed_without_using_a_later_fallback(): void
    {
        [$operation] = $this->checkout();
        $remote = $this->remote($operation);
        $remote['transactions']['payments'][0]['date_approved'] = 'not-a-provider-date';
        $remote['last_updated_date'] = '2026-10-06T08:09:10.123Z';
        $this->fakeOrder($operation, $remote);

        $this->expectBillingFailure('provider_date_missing', fn () => app(CheckoutOrderReconciliationService::class)->reconcile($operation));

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_provider_payment_id_already_bound_to_another_charge_never_duplicates_or_rebinds(): void
    {
        [$firstOperation, $firstCharge] = $this->checkout();
        $this->fakeOrder($firstOperation, $this->remote($firstOperation));
        app(CheckoutOrderReconciliationService::class)->reconcile($firstOperation);
        [$secondOperation, $secondCharge] = $this->checkout();
        $this->fakeOrder($secondOperation, $this->remote($secondOperation));

        $this->expectBillingFailure('checkout_payment_application_failed', fn () => app(CheckoutOrderReconciliationService::class)->reconcile($secondOperation));

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame($firstCharge->id, Payment::sole()->charge_id);
        $this->assertSame(0, $firstCharge->fresh()->balanceCents());
        $this->assertSame(12900, $secondCharge->fresh()->balanceCents());
    }

    public function test_loyalty_orders_keep_frozen_amounts_and_reconcile_after_capacity_change(): void
    {
        $this->assertDatabaseCount('billing_plan_versions', 0);
        $this->contractSolutions(['loyalty', 'smart-links']);
        $subscription = $this->a->currentSubscription()->firstOrFail();
        $commercial = app(\App\Services\LoyaltyCommercial::class);
        $commercial->solution($subscription)->update(['limits' => ['active_customers' => 500]]);
        [$oldOperation, $oldCharge] = $this->checkout('100.00', 'subscription', $subscription->id);
        $commercial->changeTier($this->a, 'business');
        [$newOperation, $newCharge] = $this->checkout('150.00', 'subscription', $subscription->id, 50);
        $this->assertSame('100.00', $oldCharge->fresh()->amount);
        $this->assertSame('0.00', $oldCharge->fresh()->loyalty_surcharge_snapshot);
        $this->assertSame('100.00', $subscription->fresh()->amount);
        foreach ([[$oldOperation, $oldCharge, '100.00'], [$newOperation, $newCharge, '150.00']] as [$operation, $charge, $amount]) {
            $remote = $this->remote($operation, $amount);
            $remote['transactions']['payments'][0]['id'] = 'PAY_FICTITIOUS_'.$charge->id;
            $this->fakeOrder($operation, $remote);
            $result = app(CheckoutOrderReconciliationService::class)->reconcile($operation);
            $this->assertSame('reconciled', $result->outcome);
            $this->assertSame('paid', $charge->fresh()->status);
            $this->assertSame($amount, $result->payment->amount);
            $this->assertSame('already_reconciled', app(CheckoutOrderReconciliationService::class)->reconcile($operation->fresh())->outcome);
        }
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('billing_plan_versions', 0);
        $this->assertSame('50.00', $newCharge->fresh()->loyalty_surcharge_snapshot);
        $this->assertSame(2, $subscription->solutions()->count());
        $this->actingAs($this->client)->get('/admin/smart-links')->assertOk();
    }

    public function test_subscription_charge_uses_the_existing_contractual_coverage_path(): void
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
        [$operation, $charge] = $this->checkout('100.00', 'subscription', $subscription->id);
        $remote = $this->remote($operation, '100.00');
        $remote['transactions']['payments'][0]['date_approved'] = '2026-10-05T14:00:00Z';
        $this->fakeOrder($operation, $remote);

        $result = app(CheckoutOrderReconciliationService::class)->reconcile($operation);

        $this->assertSame('reconciled', $result->outcome);
        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertSame('2026-10-05T14:00:00+00:00', $result->payment->paid_at->toIso8601String());
        $this->assertSame('2026-10-05', $charge->fresh()->period_start->toDateString());
        $this->assertSame('2026-11-05', $subscription->fresh()->paid_through->toDateString());
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_production_live_manual_order_reconciles_once_without_changing_subscription(): void
    {
        $this->productionMode();
        [$operation, $charge] = $this->checkout();
        $subscription = $this->a->currentSubscription()->firstOrFail();
        $before = $subscription->attributesToArray();
        $this->fakeOrder($operation, $this->remote($operation));

        $first = app(CheckoutOrderReconciliationService::class)->reconcile($operation);
        $second = app(CheckoutOrderReconciliationService::class)->reconcile($operation->fresh());

        $this->assertSame('reconciled', $first->outcome);
        $this->assertSame('already_reconciled', $second->outcome);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', [
            'charge_id' => $charge->id,
            'provider' => 'mercadopago',
            'provider_environment' => 'production',
            'provider_account_id' => '2002',
        ]);
        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertSame($before, $subscription->fresh()->attributesToArray());
    }

    public function test_production_live_contractual_order_extends_coverage_once(): void
    {
        $this->productionMode();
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
        [$operation, $charge] = $this->checkout('100.00', 'subscription', $subscription->id);
        $this->fakeOrder($operation, $this->remote($operation, '100.00'));

        $first = app(CheckoutOrderReconciliationService::class)->reconcile($operation);
        $coveredThrough = $subscription->fresh()->paid_through;
        $second = app(CheckoutOrderReconciliationService::class)->reconcile($operation->fresh());

        $this->assertSame('reconciled', $first->outcome);
        $this->assertSame('already_reconciled', $second->outcome);
        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertSame('2026-11-05', $coveredThrough->toDateString());
        $this->assertTrue($coveredThrough->eq($subscription->fresh()->paid_through));
        $this->assertDatabaseCount('payments', 1);
    }

    #[DataProvider('productionCorrelationFailures')]
    public function test_production_order_correlations_fail_closed(array $override, string $expected): void
    {
        $this->productionMode();
        [$operation] = $this->checkout();
        $this->fakeOrder($operation, array_replace($this->remote($operation), $override));

        $this->expectBillingFailure($expected, fn () => app(CheckoutOrderReconciliationService::class)->reconcile($operation));

        $this->assertDatabaseCount('payments', 0);
    }

    public static function productionCorrelationFailures(): array
    {
        return [
            'sandbox resource' => [['live_mode' => false], 'production_resource_required'],
            'wrong account' => [['user_id' => '9999'], 'provider_account_mismatch'],
            'wrong reference' => [['external_reference' => (string) Str::uuid()], 'unknown_checkout_reference'],
            'wrong amount' => [['total_amount' => '130.00'], 'amount_or_currency_mismatch'],
            'wrong currency' => [['currency' => 'USD'], 'amount_or_currency_mismatch'],
        ];
    }

    public function test_production_order_without_live_mode_uses_remaining_correlations(): void
    {
        $this->productionMode();
        [$operation] = $this->checkout();
        $remote = $this->remote($operation);
        unset($remote['live_mode']);
        $this->fakeOrder($operation, $remote);

        $result = app(CheckoutOrderReconciliationService::class)->reconcile($operation);

        $this->assertSame('reconciled', $result->outcome);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_production_existing_order_reconciles_after_organization_is_blocked(): void
    {
        $this->productionMode();
        config(['mercadopago.production_organization_ids' => []]);
        [$operation] = $this->checkout();
        $operation->organization->forceFill(['mercadopago_checkout_blocked' => true])->save();
        $this->fakeOrder($operation, $this->remote($operation));

        $result = app(CheckoutOrderReconciliationService::class)->reconcile($operation);

        $this->assertSame('reconciled', $result->outcome);
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('paid', $operation->charge->fresh()->status);
    }

    public function test_command_is_idempotent_and_prints_only_sanitized_identifiers(): void
    {
        [$operation] = $this->checkout();
        $this->fakeOrder($operation, $this->remote($operation));

        $this->assertSame(0, Artisan::call('billing:reconcile-checkout', ['operation' => $operation->id]));
        $first = Artisan::output();
        $this->assertStringContainsString('result=reconciled', $first);
        $this->assertSame(0, Artisan::call('billing:reconcile-checkout', ['operation' => $operation->id]));
        $second = Artisan::output();
        $this->assertStringContainsString('result=already_reconciled', $second);

        $output = $first.$second;
        $this->assertStringNotContainsString('TEST-secret-reconciliation-token', $output);
        $this->assertStringNotContainsString('Authorization', $output);
        $this->assertStringNotContainsString('card_token', $output);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('billing_events', 1);
    }

    private function checkout(string $amount = '129.00', string $kind = 'manual', ?int $subscriptionId = null, int $loyaltySurcharge = 0): array
    {
        $charge = $this->a->charges()->create([
            'subscription_id' => $subscriptionId,
            'kind' => $kind,
            'amount' => $amount,
            'loyalty_surcharge_snapshot' => $loyaltySurcharge,
            'currency' => 'MXN',
            'due_date' => now()->toDateString(),
            'status' => 'pending',
            'concept' => 'Checkout reconciliable',
        ]);
        $id = (string) Str::uuid();
        $orderId = 'ORD_'.$id;
        $operation = BillingOperation::create([
            'id' => $id,
            'organization_id' => $this->a->id,
            'charge_id' => $charge->id,
            'provider' => 'mercadopago',
            'provider_environment' => config('mercadopago.environment'),
            'provider_account_id' => (string) config('mercadopago.account_id'),
            'kind' => BillingOperation::KIND_CREATE_CHECKOUT,
            'status' => 'completed',
            'idempotency_key' => hash('sha256', $id),
            'provider_resource_id' => $orderId,
            'request_data' => [
                'charge_id' => $charge->id,
                'organization_id' => $this->a->id,
                'amount_cents' => (int) round(((float) $amount) * 100),
                'currency' => 'MXN',
                'concept' => $charge->concept,
                'balance_snapshot_cents' => (int) round(((float) $amount) * 100),
                'external_reference' => $id,
                'checkout_attempt' => 1,
                'provider_result' => [
                    'id' => $orderId,
                    'status' => 'created',
                    'checkout_url' => 'https://sandbox.mercadopago.test/checkout/'.$id,
                ],
            ],
            'attempts' => 1,
            'completed_at' => now(),
        ]);

        return [$operation, $charge];
    }

    private function remote(BillingOperation $operation, string $amount = '129.00'): array
    {
        return [
            'id' => $operation->provider_resource_id,
            'status' => 'processed',
            'status_detail' => 'accredited',
            'external_reference' => $operation->id,
            'total_amount' => $amount,
            'currency' => 'MXN',
            'user_id' => (string) config('mercadopago.account_id'),
            'live_mode' => config('mercadopago.environment') === 'production',
            'transactions' => ['payments' => [[
                'id' => 'PAY_RECONCILED_001',
                'status' => 'processed',
                'status_detail' => 'accredited',
                'amount' => $amount,
                'paid_amount' => $amount,
                'date_approved' => '2026-10-05T14:00:00Z',
                'date_last_updated' => '2026-10-05T14:00:00Z',
                'payment_method' => ['id' => 'visa', 'type' => 'credit_card', 'installments' => 1],
            ]]],
        ];
    }

    private function fakeOrder(BillingOperation $operation, array $remote): void
    {
        Http::fake([
            'https://api.mercadopago.com/users/me' => Http::response([
                'id' => (int) config('mercadopago.account_id'),
                'live_mode' => config('mercadopago.environment') === 'production',
            ]),
            'https://api.mercadopago.com/v1/orders/'.$operation->provider_resource_id => Http::response($remote),
        ]);
    }

    private function expectBillingFailure(string $message, callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected BillingFailure: '.$message);
        } catch (BillingFailure $error) {
            $this->assertSame($message, $error->getMessage());
        }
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
