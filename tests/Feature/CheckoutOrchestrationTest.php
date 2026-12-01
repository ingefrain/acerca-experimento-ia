<?php

namespace Tests\Feature;

use App\Billing\BillingFailure;
use App\Billing\BillingOperations;
use App\Billing\CheckoutOrderReconciliationService;
use App\Billing\ProviderHttpFailure;
use App\Models\BillingOperation;
use App\Models\Charge;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class CheckoutOrchestrationTest extends TestCase
{
    use CreatesSaas { setUp as private setUpSaas; }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpSaas();
        $this->actingAs($this->client);
        config([
            'mercadopago.enabled' => true,
            'mercadopago.checkout_enabled' => true,
            'mercadopago.environment' => 'sandbox',
            'mercadopago.credential_type' => 'test',
            'mercadopago.account_id' => '1001',
            'mercadopago.access_token' => 'TEST-local-checkout',
            'mercadopago.back_url' => 'https://example.test/admin/billing/return',
            'mercadopago.statement_descriptor' => 'ACERCA',
            'mercadopago.item_category_id' => 'services',
            'mercadopago.sandbox_payer_email' => 'buyer@testuser.com',
            'mercadopago.sandbox_organization_ids' => [$this->a->id],
        ]);
        Http::preventStrayRequests();
    }

    public function test_checkout_is_created_once_from_frozen_snapshot_and_reused_without_financial_effects(): void
    {
        $this->fakeCheckout();
        $charge = $this->charge('129.00', 'Mensualidad Menú Esencial');
        $chargeBefore = $charge->refresh()->attributesToArray();
        $subscriptionBefore = $this->a->currentSubscription()->firstOrFail()->attributesToArray();
        $paymentsBefore = Payment::count();

        $first = app(BillingOperations::class)->createCheckoutForCharge($charge);
        $second = app(BillingOperations::class)->createCheckoutForCharge($charge->fresh());
        /** @var BillingOperation $operation */
        $operation = $first['operation']->refresh();
        $snapshot = $operation->request_data;

        $this->assertSame($operation->id, $snapshot['external_reference']);
        $this->assertSame($operation->id, $snapshot['provider_result']['external_reference']);
        $this->assertSame('ORD_'.$operation->id, $operation->provider_resource_id);
        $this->assertSame('completed', $operation->status);
        $this->assertSame(1, $operation->attempts);
        $this->assertNotNull($operation->completed_at);
        $this->assertSame('created', $snapshot['provider_result']['status']);
        $this->assertSame('ready', $snapshot['provider_result']['status_detail']);
        $this->assertSame('129.00', $snapshot['provider_result']['amount']);
        $this->assertSame('MXN', $snapshot['provider_result']['currency']);
        $this->assertSame($first['provider_order_id'], $second['provider_order_id']);
        $this->assertSame($first['checkout_url'], $second['checkout_url']);
        $this->assertSame('created', $first['provider_status']);

        $orders = Http::recorded(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://api.mercadopago.com/v1/orders');
        $this->assertCount(1, $orders);
        $this->assertSame(1, $this->orderLookupCount());
        [$request] = $orders->first();
        $this->assertSame($operation->idempotency_key, $request->header('X-Idempotency-Key')[0]);
        $this->assertSame($snapshot['external_reference'], $request['external_reference']);
        $this->assertSame('129.00', $request['total_amount']);
        $this->assertSame('Mensualidad Menú Esencial', $request['items'][0]['description']);
        $this->assertSame(1, $request['items'][0]['quantity']);
        $this->assertSame('129.00', $request['items'][0]['unit_price']);
        $this->assertArrayNotHasKey('total_amount', $request['items'][0]);
        $this->assertArrayNotHasKey('category_id', $request['items'][0]);
        $this->assertArrayNotHasKey('additional_info', $request->data());
        $this->assertSame('ACERCA', $request['config']['statement_descriptor']);
        $this->assertSame('buyer@testuser.com', $snapshot['payer_email']);
        $this->assertSame('buyer@testuser.com', $request['payer']['email']);
        $this->assertSame($this->client->created_at->clone()->utc()->format('Y-m-d\TH:i:s.v\Z'), $snapshot['payer_registration_date']);
        $this->assertArrayNotHasKey('first_name', $request['payer']);
        $this->assertArrayNotHasKey('last_name', $request['payer']);
        $this->assertSame('https://example.test/admin/billing/return', $request['config']['online']['success_url']);

        $this->assertSame($paymentsBefore, Payment::count());
        $this->assertSame($chargeBefore, $charge->fresh()->attributesToArray());
        $this->assertSame($subscriptionBefore, $this->a->currentSubscription()->firstOrFail()->attributesToArray());
    }

    #[DataProvider('safeSandboxLiveModeSignals')]
    public function test_completed_checkout_accepts_non_live_remote_signals(array $override, array $remove): void
    {
        $this->fakeCheckout(existingOverride: $override, existingRemove: $remove);
        $charge = $this->charge('129.00');

        $first = app(BillingOperations::class)->createCheckoutForCharge($charge);
        $second = app(BillingOperations::class)->createCheckoutForCharge($charge->fresh());

        $this->assertSame($first['operation']->id, $second['operation']->id);
        $this->assertSame(1, $this->orderRequestCount());
        $this->assertSame(1, $this->orderLookupCount());
        $this->assertDatabaseCount('billing_operations', 1);
        $this->assertDatabaseCount('payments', 0);
    }

    public static function safeSandboxLiveModeSignals(): array
    {
        return [
            'false' => [['live_mode' => false], []],
            'null' => [['live_mode' => null], []],
            'absent' => [[], ['live_mode']],
        ];
    }

    #[DataProvider('unsafeHistoricalCorrelationsWithUnknownLiveMode')]
    public function test_completed_checkout_keeps_other_correlations_fail_closed(array $override): void
    {
        $this->fakeCheckout(existingOverride: array_replace(['live_mode' => null], $override));
        $charge = $this->charge('129.00');
        app(BillingOperations::class)->createCheckoutForCharge($charge);

        $this->expectBillingFailure(
            'checkout_correlation_mismatch',
            fn () => app(BillingOperations::class)->createCheckoutForCharge($charge->fresh()),
        );

        $this->assertSame(1, $this->orderRequestCount());
        $this->assertDatabaseCount('billing_operations', 1);
        $this->assertDatabaseCount('payments', 0);
    }

    public static function unsafeHistoricalCorrelationsWithUnknownLiveMode(): array
    {
        return [
            'explicit live mode' => [['live_mode' => true]],
            'provider account mismatch' => [['user_id' => '9999']],
            'amount mismatch' => [['total_amount' => '130.00']],
            'currency mismatch' => [['currency' => 'USD']],
            'external reference mismatch' => [['external_reference' => 'different-reference']],
        ];
    }

    public function test_new_order_with_null_live_mode_completes(): void
    {
        $this->fakeCheckout(['live_mode' => null]);
        $charge = $this->charge('129.00');

        $result = app(BillingOperations::class)->createCheckoutForCharge($charge);

        $this->assertSame('completed', $result['operation']->status);
        $this->assertSame(1, $this->orderRequestCount());
        $this->assertDatabaseCount('payments', 0);
    }

    #[DataProvider('unusableCheckoutStatuses')]
    public function test_unusable_completed_checkout_creates_a_new_historical_attempt(string $status): void
    {
        $this->fakeCheckout(existingStatus: $status);
        $charge = $this->charge('129.00');
        $subscriptionBefore = $this->a->currentSubscription()->firstOrFail()->attributesToArray();

        $first = app(BillingOperations::class)->createCheckoutForCharge($charge)['operation']->refresh();
        $firstBefore = $first->attributesToArray();
        $second = app(BillingOperations::class)->createCheckoutForCharge($charge->fresh())['operation']->refresh();
        $reused = app(BillingOperations::class)->createCheckoutForCharge($charge->fresh())['operation']->refresh();

        $this->assertNotSame($first->id, $second->id);
        $this->assertNotSame($first->idempotency_key, $second->idempotency_key);
        $this->assertSame(1, $first->request_data['checkout_attempt']);
        $this->assertSame(2, $second->request_data['checkout_attempt']);
        $this->assertSame($first->id, $second->request_data['previous_checkout_operation_id']);
        $this->assertSame($firstBefore, $first->fresh()->attributesToArray());
        $this->assertSame('completed', $second->status);
        $this->assertSame($second->id, $reused->id);
        $this->assertSame(2, $this->orderRequestCount());
        $this->assertSame(2, $this->orderLookupCount());
        $this->assertDatabaseCount('billing_operations', 2);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(12900, $charge->fresh()->balanceCents());
        $this->assertSame($subscriptionBefore, $this->a->currentSubscription()->firstOrFail()->attributesToArray());
    }

    public static function unusableCheckoutStatuses(): array
    {
        return [
            'expired' => ['expired'],
            'canceled' => ['canceled'],
            'failed' => ['failed'],
        ];
    }

    public function test_production_block_during_historical_lookup_prevents_checkout_renewal(): void
    {
        $this->productionMode();
        $this->fakeCheckout();
        $charge = $this->charge('129.00');
        $historical = app(BillingOperations::class)->createCheckoutForCharge($charge)['operation']->refresh();

        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($historical) {
            if (parse_url($request->url(), PHP_URL_PATH) === '/users/me') {
                return Http::response(['id' => 2002, 'live_mode' => true]);
            }
            if ($request->method() === 'GET') {
                $this->a->forceFill(['mercadopago_checkout_blocked' => true])->save();

                return Http::response($this->existingRemoteOrder($historical, 'expired'));
            }

            return Http::response(['error' => 'unexpected_order_creation'], 500);
        });

        $this->expectBillingFailure(
            'organization_checkout_blocked',
            fn () => app(BillingOperations::class)->createCheckoutForCharge($charge->fresh()),
        );

        $this->assertTrue($this->a->fresh()->mercadopago_checkout_blocked);
        $this->assertDatabaseCount('billing_operations', 1);
        $this->assertSame($historical->id, BillingOperation::sole()->id);
        $this->assertSame(0, $this->orderRequestCount());
        $this->assertSame(1, $this->orderLookupCount());
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_materialized_completed_checkout_with_remote_404_creates_one_new_historical_attempt(): void
    {
        $this->fakeCheckout(existingHttpStatus: 404);
        $charge = $this->charge('129.00');
        $subscriptionBefore = $this->a->currentSubscription()->firstOrFail()->attributesToArray();

        $first = app(BillingOperations::class)->createCheckoutForCharge($charge)['operation']->refresh();
        $firstBefore = $first->attributesToArray();
        $second = app(BillingOperations::class)->createCheckoutForCharge($charge->fresh())['operation']->refresh();
        $reused = app(BillingOperations::class)->createCheckoutForCharge($charge->fresh())['operation']->refresh();

        $this->assertNotSame($first->id, $second->id);
        $this->assertNotSame($first->idempotency_key, $second->idempotency_key);
        $this->assertSame($charge->id, $second->charge_id);
        $this->assertSame(2, $second->request_data['checkout_attempt']);
        $this->assertSame($first->id, $second->request_data['previous_checkout_operation_id']);
        $this->assertSame($firstBefore, $first->fresh()->attributesToArray());
        $this->assertSame($second->id, $reused->id);
        $this->assertSame(2, $this->orderRequestCount());
        $this->assertDatabaseCount('billing_operations', 2);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(12900, $charge->fresh()->balanceCents());
        $this->assertSame($subscriptionBefore, $this->a->currentSubscription()->firstOrFail()->attributesToArray());
    }

    #[DataProvider('nonRenewableHistoricalLookupFailures')]
    public function test_non_404_historical_lookup_http_failure_remains_fail_closed(int $status): void
    {
        $this->fakeCheckout(existingHttpStatus: $status);
        $charge = $this->charge('129.00');
        $first = app(BillingOperations::class)->createCheckoutForCharge($charge)['operation']->refresh();
        $before = $first->attributesToArray();

        try {
            app(BillingOperations::class)->createCheckoutForCharge($charge->fresh());
            $this->fail('Expected ProviderHttpFailure.');
        } catch (ProviderHttpFailure $error) {
            $this->assertSame($status, $error->httpStatus);
            $this->assertSame('provider_http_'.$status, $error->publicCode());
        }

        $this->assertSame($before, $first->fresh()->attributesToArray());
        $this->assertDatabaseCount('billing_operations', 1);
        $this->assertSame(1, $this->orderRequestCount());
        $this->assertDatabaseCount('payments', 0);
    }

    public static function nonRenewableHistoricalLookupFailures(): array
    {
        return [
            'bad request' => [400],
            'unauthorized' => [401],
            'forbidden' => [403],
            'conflict' => [409],
            'unprocessable entity' => [422],
            'server error' => [500],
        ];
    }

    public function test_historical_lookup_transport_failure_remains_fail_closed(): void
    {
        $this->fakeCheckout(existingTransportFailure: true);
        $charge = $this->charge('129.00');
        $first = app(BillingOperations::class)->createCheckoutForCharge($charge)['operation']->refresh();
        $before = $first->attributesToArray();

        $this->expectBillingFailure('provider_transport_failure', fn () => app(BillingOperations::class)->createCheckoutForCharge($charge->fresh()));

        $this->assertSame($before, $first->fresh()->attributesToArray());
        $this->assertDatabaseCount('billing_operations', 1);
        $this->assertSame(1, $this->orderRequestCount());
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_partial_payment_uses_only_the_frozen_balance(): void
    {
        $this->fakeCheckout();
        $charge = $this->charge('500.00');
        $this->payment($charge, '200.00');
        $paymentsBefore = Payment::count();

        $result = app(BillingOperations::class)->createCheckoutForCharge($charge);
        $operation = $result['operation']->refresh();

        $this->assertSame(30000, $operation->request_data['amount_cents']);
        $this->assertSame('300.00', $operation->request_data['provider_result']['amount']);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.mercadopago.com/v1/orders'
            && $request['total_amount'] === '300.00');
        $this->assertSame($paymentsBefore, Payment::count());
        $this->assertSame('pending', $charge->fresh()->status);
    }

    public function test_partial_payment_after_completed_checkout_renews_only_the_remaining_balance(): void
    {
        $this->fakeCheckout();
        $charge = $this->charge('500.00');
        $first = app(BillingOperations::class)->createCheckoutForCharge($charge)['operation'];
        $this->payment($charge, '200.00');

        $second = app(BillingOperations::class)->createCheckoutForCharge($charge->fresh())['operation']->refresh();

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(30000, $second->request_data['amount_cents']);
        $this->assertSame(30000, $second->request_data['balance_snapshot_cents']);
        $this->assertSame('300.00', $second->request_data['provider_result']['amount']);
        $this->assertSame(1, Payment::count());
        $this->assertSame(30000, $charge->fresh()->balanceCents());
        $this->assertSame(2, $this->orderRequestCount());
    }

    #[DataProvider('invalidRemoteResults')]
    public function test_remote_correlation_mismatch_is_uncertain_and_never_completes(array $override, array $remove = []): void
    {
        $this->fakeCheckout($override, $remove);
        $charge = $this->charge('129.00');

        $this->expectBillingFailure(
            in_array('id', $remove, true) || in_array('checkout_url', $remove, true)
                ? 'provider_invalid_response'
                : 'checkout_correlation_mismatch',
            fn () => app(BillingOperations::class)->createCheckoutForCharge($charge),
        );

        $operation = BillingOperation::where('charge_id', $charge->id)->sole();
        $this->assertSame('uncertain', $operation->status);
        $this->assertNull($operation->provider_resource_id);
        $this->assertArrayNotHasKey('provider_result', $operation->request_data);
        $this->expectBillingFailure('checkout_creation_uncertain', fn () => app(BillingOperations::class)->createCheckoutForCharge($charge));
        $this->assertSame(1, $this->orderRequestCount());
        $this->assertDatabaseCount('payments', 0);
    }

    public static function invalidRemoteResults(): array
    {
        return [
            'missing order id' => [[], ['id']],
            'missing checkout url' => [[], ['checkout_url']],
            'external reference mismatch' => [['external_reference' => 'different-reference']],
            'amount mismatch' => [['total_amount' => '130.00']],
            'currency mismatch' => [['currency' => 'USD']],
            'new order status mismatch' => [['status' => 'processed']],
            'provider account mismatch' => [['user_id' => '9999']],
            'explicit live mode' => [['live_mode' => true]],
        ];
    }

    public function test_definitive_http_failure_marks_failed_and_allows_a_new_operation(): void
    {
        $orderAttempts = 0;
        Http::fake(function (Request $request) use (&$orderAttempts) {
            if (parse_url($request->url(), PHP_URL_PATH) === '/users/me') {
                return Http::response(['id' => 1001, 'live_mode' => false]);
            }
            $orderAttempts++;
            if ($orderAttempts === 1) {
                return Http::response(['error' => 'bad_request', 'message' => 'Order rejected'], 400);
            }

            return Http::response($this->remoteOrder($request), 201);
        });
        $charge = $this->charge('129.00');

        $this->expectBillingFailure('provider_http_400', fn () => app(BillingOperations::class)->createCheckoutForCharge($charge));
        $failed = BillingOperation::where('charge_id', $charge->id)->sole();
        $this->assertSame('failed', $failed->status);
        $this->assertNull($failed->provider_resource_id);

        $result = app(BillingOperations::class)->createCheckoutForCharge($charge);
        $this->assertSame('completed', $result['operation']->status);
        $this->assertNotSame($failed->id, $result['operation']->id);
        $this->assertNotSame($failed->idempotency_key, $result['operation']->idempotency_key);
        $this->assertSame('failed', $failed->fresh()->status);
        $this->assertNull($failed->fresh()->provider_resource_id);
        $this->assertSame('pending', $charge->fresh()->status);
        $this->assertSame(12900, $charge->fresh()->balanceCents());
        $this->assertSame(2, $this->orderRequestCount());
        $this->assertDatabaseCount('billing_operations', 2);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_transport_failure_is_uncertain_and_blocks_another_order(): void
    {
        Http::fake([
            'https://api.mercadopago.com/users/me' => Http::response(['id' => 1001, 'live_mode' => false]),
            'https://api.mercadopago.com/v1/orders' => Http::failedConnection(),
        ]);
        $charge = $this->charge('129.00');

        $this->expectBillingFailure('provider_transport_failure', fn () => app(BillingOperations::class)->createCheckoutForCharge($charge));
        $operation = BillingOperation::where('charge_id', $charge->id)->sole();
        $this->assertSame('uncertain', $operation->status);

        $this->expectBillingFailure('checkout_creation_uncertain', fn () => app(BillingOperations::class)->createCheckoutForCharge($charge));
        $this->assertSame(1, $this->orderRequestCount());
        $this->assertDatabaseCount('billing_operations', 1);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_production_checkout_creates_one_scoped_order_and_reuses_it(): void
    {
        $this->productionMode();
        $this->fakeCheckout();
        $charge = $this->charge('129.00');

        $first = app(BillingOperations::class)->createCheckoutForCharge($charge);
        $second = app(BillingOperations::class)->createCheckoutForCharge($charge->fresh());
        $operation = $first['operation']->refresh();

        $this->assertSame('completed', $operation->status);
        $this->assertSame('production', $operation->provider_environment);
        $this->assertSame('2002', $operation->provider_account_id);
        $this->assertSame('https://acerca.mx/admin/account/billing/return', $operation->request_data['return_url']);
        $this->assertSame($first['provider_order_id'], $second['provider_order_id']);
        $this->assertSame($first['checkout_url'], $second['checkout_url']);
        $this->assertSame(1, $this->orderRequestCount());
        $this->assertSame(1, $this->orderLookupCount());
        $this->assertDatabaseCount('billing_operations', 1);
        $this->assertDatabaseCount('payments', 0);
    }

    #[DataProvider('invalidProductionOrderResponses')]
    public function test_production_order_response_correlations_fail_closed(array $override): void
    {
        $this->productionMode();
        $this->fakeCheckout($override);
        $charge = $this->charge('129.00');

        $this->expectBillingFailure('checkout_correlation_mismatch', fn () => app(BillingOperations::class)->createCheckoutForCharge($charge));

        $operation = BillingOperation::where('charge_id', $charge->id)->sole();
        $this->assertSame('uncertain', $operation->status);
        $this->assertSame(1, $this->orderRequestCount());
        $this->assertDatabaseCount('payments', 0);
    }

    public static function invalidProductionOrderResponses(): array
    {
        return [
            'sandbox live mode' => [['live_mode' => false]],
            'account mismatch' => [['user_id' => '9999']],
            'external reference mismatch' => [['external_reference' => 'different-reference']],
            'amount mismatch' => [['total_amount' => '130.00']],
            'currency mismatch' => [['currency' => 'USD']],
        ];
    }

    public function test_production_order_with_null_live_mode_completes(): void
    {
        $this->productionMode();
        $this->fakeCheckout(['live_mode' => null]);
        $charge = $this->charge('129.00');

        $result = app(BillingOperations::class)->createCheckoutForCharge($charge);

        $this->assertSame('completed', $result['operation']->status);
        $this->assertSame(1, $this->orderRequestCount());
    }

    #[DataProvider('productionPreconditionFailures')]
    public function test_production_preconditions_block_before_order_post(array $override, string $expected): void
    {
        $this->productionMode();
        config($override);
        Http::fake(['https://api.mercadopago.com/users/me' => Http::response(['id' => 2002, 'live_mode' => true])]);
        $charge = $this->charge('129.00');

        $this->expectBillingFailure($expected, fn () => app(BillingOperations::class)->createCheckoutForCharge($charge));

        $this->assertSame(0, $this->orderRequestCount());
        $this->assertDatabaseCount('billing_operations', 0);
    }

    public static function productionPreconditionFailures(): array
    {
        return [
            'checkout disabled' => [['mercadopago.checkout_enabled' => false], 'checkout_disabled'],
            'test credential declaration' => [['mercadopago.credential_type' => 'test'], 'production_credentials_required'],
        ];
    }

    public function test_production_blocked_organization_cannot_create_operation_or_order(): void
    {
        $this->productionMode();
        $this->a->forceFill(['mercadopago_checkout_blocked' => true])->save();
        Http::fake();
        $charge = $this->charge('129.00');

        $this->expectBillingFailure('organization_checkout_blocked', fn () => app(BillingOperations::class)->createCheckoutForCharge($charge));

        Http::assertNothingSent();
        $this->assertDatabaseCount('billing_operations', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_production_account_mismatch_blocks_before_order_post(): void
    {
        $this->productionMode();
        Http::fake(['https://api.mercadopago.com/users/me' => Http::response(['id' => 9999, 'live_mode' => true])]);
        $charge = $this->charge('129.00');

        $this->expectBillingFailure('production_seller_required', fn () => app(BillingOperations::class)->createCheckoutForCharge($charge));

        $this->assertSame(0, $this->orderRequestCount());
        $this->assertDatabaseCount('billing_operations', 0);
    }

    public function test_sandbox_never_uses_production_allowlist(): void
    {
        config([
            'mercadopago.sandbox_organization_ids' => [],
            'mercadopago.production_organization_ids' => [$this->a->id],
        ]);
        Http::fake();
        $charge = $this->charge('129.00');

        $this->expectBillingFailure('organization_not_sandbox', fn () => app(BillingOperations::class)->createCheckoutForCharge($charge));

        Http::assertNothingSent();
        $this->assertDatabaseCount('billing_operations', 0);
    }

    public function test_production_transport_ambiguity_is_uncertain_and_never_reposts(): void
    {
        $this->productionMode();
        Http::fake([
            'https://api.mercadopago.com/users/me' => Http::response(['id' => 2002, 'live_mode' => true]),
            'https://api.mercadopago.com/v1/orders' => Http::failedConnection(),
        ]);
        $charge = $this->charge('129.00');

        $this->expectBillingFailure('provider_transport_failure', fn () => app(BillingOperations::class)->createCheckoutForCharge($charge));
        $operation = BillingOperation::where('charge_id', $charge->id)->sole();
        $this->assertSame('uncertain', $operation->status);
        $this->expectBillingFailure('checkout_creation_uncertain', fn () => app(BillingOperations::class)->createCheckoutForCharge($charge));
        $this->assertSame(1, $this->orderRequestCount());
        $this->assertDatabaseCount('billing_operations', 1);
    }

    public function test_production_expired_order_renews_with_history_and_stable_attempts(): void
    {
        $this->productionMode();
        $this->fakeCheckout(existingStatus: 'expired');
        $charge = $this->charge('129.00');

        $first = app(BillingOperations::class)->createCheckoutForCharge($charge)['operation']->refresh();
        $second = app(BillingOperations::class)->createCheckoutForCharge($charge->fresh())['operation']->refresh();
        $reused = app(BillingOperations::class)->createCheckoutForCharge($charge->fresh())['operation']->refresh();

        $this->assertSame(1, $first->request_data['checkout_attempt']);
        $this->assertSame(2, $second->request_data['checkout_attempt']);
        $this->assertSame($first->id, $second->request_data['previous_checkout_operation_id']);
        $this->assertSame($second->id, $reused->id);
        $this->assertSame(2, $this->orderRequestCount());
        $this->assertDatabaseCount('billing_operations', 2);
    }

    public function test_complete_production_manual_checkout_flow_settles_once_without_contract_change(): void
    {
        $this->productionMode();
        $this->fakeCheckout();
        $subscription = $this->a->currentSubscription()->firstOrFail();
        $subscriptionBefore = $subscription->attributesToArray();
        $charge = $this->charge('49.00', 'Production manual fake');

        $created = app(BillingOperations::class)->createCheckoutForCharge($charge);
        $this->assertSame(1, $this->orderRequestCount());
        $operation = $created['operation']->refresh();
        $this->fakeAccreditedProductionOrder($operation, '49.00');
        $first = app(CheckoutOrderReconciliationService::class)->reconcile($operation);
        $second = app(CheckoutOrderReconciliationService::class)->reconcile($operation->fresh());

        $this->assertSame('reconciled', $first->outcome);
        $this->assertSame('already_reconciled', $second->outcome);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', [
            'charge_id' => $charge->id,
            'provider_environment' => 'production',
            'provider_account_id' => '2002',
        ]);
        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertSame(0, $charge->fresh()->load('payments')->balanceCents());
        $this->assertSame($subscriptionBefore, $subscription->fresh()->attributesToArray());
    }

    public function test_complete_production_contractual_checkout_flow_extends_coverage_once(): void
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
        $this->fakeCheckout();
        $charge = $this->charge('100.00', 'Production contractual fake', 'subscription', $subscription->id);

        $operation = app(BillingOperations::class)->createCheckoutForCharge($charge)['operation']->refresh();
        $this->assertSame(1, $this->orderRequestCount());
        $this->fakeAccreditedProductionOrder($operation, '100.00');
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

    private function fakeCheckout(
        array $override = [],
        array $remove = [],
        ?string $existingStatus = null,
        ?int $existingHttpStatus = null,
        bool $existingTransportFailure = false,
        array $existingOverride = [],
        array $existingRemove = [],
    ): void {
        Http::fake(function (Request $request) use ($override, $remove, $existingStatus, $existingHttpStatus, $existingTransportFailure, $existingOverride, $existingRemove) {
            if (parse_url($request->url(), PHP_URL_PATH) === '/users/me') {
                return Http::response([
                    'id' => (int) config('mercadopago.account_id'),
                    'live_mode' => config('mercadopago.environment') === 'production',
                ]);
            }
            if ($request->method() === 'GET') {
                $operation = BillingOperation::where('provider_resource_id', basename(parse_url($request->url(), PHP_URL_PATH)))->firstOrFail();
                if (($operation->request_data['checkout_attempt'] ?? 1) === 1) {
                    if ($existingTransportFailure) {
                        return Http::failedConnection();
                    }
                    if ($existingHttpStatus !== null) {
                        return Http::response(['error' => 'order_not_found'], $existingHttpStatus);
                    }
                }
                $remote = $this->existingRemoteOrder(
                    $operation,
                    ($operation->request_data['checkout_attempt'] ?? 1) === 1 && $existingStatus !== null ? $existingStatus : 'created',
                );
                $remote = array_replace($remote, $existingOverride);
                foreach ($existingRemove as $field) {
                    unset($remote[$field]);
                }

                return Http::response($remote);
            }
            $remote = array_replace($this->remoteOrder($request), $override);
            foreach ($remove as $field) {
                unset($remote[$field]);
            }

            return Http::response($remote, 201);
        });
    }

    private function remoteOrder(Request $request): array
    {
        return [
            'id' => 'ORD_'.$request['external_reference'],
            'status' => 'created',
            'status_detail' => 'ready',
            'checkout_url' => 'https://sandbox.mercadopago.test/checkout/'.$request['external_reference'],
            'external_reference' => $request['external_reference'],
            'total_amount' => $request['total_amount'],
            'currency' => 'MXN',
            'user_id' => (string) config('mercadopago.account_id'),
            'live_mode' => config('mercadopago.environment') === 'production',
        ];
    }

    private function existingRemoteOrder(BillingOperation $operation, string $status): array
    {
        $snapshot = $operation->request_data;

        return [
            'id' => $operation->provider_resource_id,
            'status' => $status,
            'status_detail' => $status === 'created' ? 'ready' : $status,
            'external_reference' => $operation->id,
            'total_amount' => number_format($snapshot['amount_cents'] / 100, 2, '.', ''),
            'currency' => $snapshot['currency'],
            'user_id' => (string) config('mercadopago.account_id'),
            'live_mode' => config('mercadopago.environment') === 'production',
        ];
    }

    private function orderRequestCount(): int
    {
        return Http::recorded(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://api.mercadopago.com/v1/orders')->count();
    }

    private function orderLookupCount(): int
    {
        return Http::recorded(fn ($request) => $request->method() === 'GET'
            && str_starts_with($request->url(), 'https://api.mercadopago.com/v1/orders/'))->count();
    }

    private function charge(
        string $amount,
        string $concept = 'Cargo de prueba',
        string $kind = 'manual',
        ?int $subscriptionId = null,
    ): Charge {
        return $this->a->charges()->create([
            'subscription_id' => $subscriptionId,
            'kind' => $kind,
            'amount' => $amount,
            'currency' => 'MXN',
            'due_date' => now(config('acerca.timezone'))->toDateString(),
            'status' => 'pending',
            'concept' => $concept,
        ]);
    }

    private function payment(Charge $charge, string $amount): Payment
    {
        return $charge->payments()->create([
            'organization_id' => $charge->organization_id,
            'amount' => $amount,
            'currency' => $charge->currency,
            'paid_at' => now(),
            'payment_method' => 'transfer',
            'concept' => 'Pago previo',
            'idempotency_key' => (string) Str::uuid(),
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
            'mercadopago.back_url' => 'https://acerca.mx/admin/account/billing/return',
            'mercadopago.production_organization_ids' => [$this->a->id],
            'mercadopago.checkout_enabled' => true,
        ]);
    }

    private function fakeAccreditedProductionOrder(BillingOperation $operation, string $amount): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.mercadopago.com/users/me' => Http::response(['id' => 2002, 'live_mode' => true]),
            'https://api.mercadopago.com/v1/orders/'.$operation->provider_resource_id => Http::response([
                'id' => $operation->provider_resource_id,
                'status' => 'processed',
                'status_detail' => 'accredited',
                'external_reference' => $operation->id,
                'total_amount' => $amount,
                'currency' => 'MXN',
                'user_id' => 2002,
                'live_mode' => true,
                'last_updated_date' => '2026-10-05T14:00:00Z',
                'transactions' => ['payments' => [[
                    'id' => 'PAY_'.str_replace('-', '', $operation->id),
                    'status' => 'processed',
                    'status_detail' => 'accredited',
                    'amount' => $amount,
                    'paid_amount' => $amount,
                    'date_approved' => '2026-10-05T14:00:00Z',
                    'date_last_updated' => '2026-10-05T14:00:00Z',
                    'payment_method' => ['id' => 'visa', 'type' => 'credit_card', 'installments' => 1],
                ]]],
            ]),
        ]);
    }
}
