<?php

namespace Tests\Feature;

use App\Billing\BillingEventInbox;
use App\Billing\MercadoPagoEventProcessor;
use App\Jobs\ProcessMercadoPagoEvent;
use App\Models\BillingEvent;
use App\Models\BillingOperation;
use App\Models\Charge;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CheckoutOrderWebhookTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-05 12:00:00');
        config(['mercadopago.enabled' => true, 'mercadopago.environment' => 'sandbox',
            'mercadopago.account_id' => '1001', 'mercadopago.access_token' => 'TEST-fake-order-token',
            'mercadopago.credential_type' => 'test', 'mercadopago.webhook_secret' => 'order-webhook-secret',
            'mercadopago.queue_connection' => 'billing_database']);
        $this->organization = Organization::create(['name' => 'Order demo', 'slug' => 'order-demo']);
        config(['mercadopago.sandbox_organization_ids' => [$this->organization->id]]);
        Http::preventStrayRequests();
    }

    public function test_order_webhook_without_accept_is_json_durable_queued_and_deduplicated(): void
    {
        Queue::fake();
        $first = $this->signedWebhook(['application_id' => 2444030693633003, 'user_id' => 3719502128, 'live_mode' => false,
            'data' => ['external_reference' => 'ext_ref_1234']]);
        $second = $this->signedWebhook(['application_id' => 2444030693633003, 'user_id' => 3719502128, 'live_mode' => false,
            'data' => ['external_reference' => 'ext_ref_1234']]);

        $first->assertOk()->assertHeader('content-type', 'application/json');
        $second->assertOk();
        $this->assertDatabaseCount('billing_events', 1);
        $event = BillingEvent::sole();
        $this->assertSame('order', $event->topic);
        $this->assertSame('2444030693633003', $event->payload['application_id']);
        $this->assertSame('3719502128', $event->payload['user_id']);
        $this->assertFalse($event->payload['live_mode']);
        $this->assertSame('ext_ref_1234', $event->payload['data']['external_reference']);
        $this->assertArrayNotHasKey('sensitive', $event->payload);
        Queue::assertPushed(ProcessMercadoPagoEvent::class);
    }

    public function test_production_order_webhook_is_persisted_and_dispatched_with_production_scope(): void
    {
        $this->productionMode();
        Queue::fake();

        $response = $this->signedWebhook([
            'user_id' => 2002,
            'live_mode' => true,
            'data' => ['external_reference' => (string) Str::uuid()],
        ]);

        $response->assertOk();
        $event = BillingEvent::sole();
        $this->assertSame('mercadopago', $event->provider);
        $this->assertSame('production', $event->provider_environment);
        $this->assertSame('2002', $event->provider_account_id);
        $this->assertSame('order', $event->topic);
        $this->assertSame('order.processed', $event->action);
        $this->assertSame('ORDER1', $event->resource_id);
        $this->assertSame('received', $event->status);
        Queue::assertPushed(ProcessMercadoPagoEvent::class);
    }

    public function test_production_live_order_webhook_materializes_one_scoped_payment(): void
    {
        $this->productionMode();
        [$operation, $charge] = $this->checkoutOperation();
        $this->fakeOrder($this->remoteOrder($operation, [
            'status' => 'processed',
            'status_detail' => 'accredited',
            'transactions' => ['payments' => [$this->accreditedPayment()]],
        ]));

        $first = $this->processOrder(identity: 'production-event-one', metadata: ['external_reference' => $operation->id]);
        $second = $this->processOrder(identity: 'production-event-two');

        $this->assertSame('processed', $first->status, $first->last_error ?? '');
        $this->assertSame('processed', $second->status, $second->last_error ?? '');
        $this->assertSame('production', $first->provider_environment);
        $this->assertSame('2002', $first->provider_account_id);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', [
            'charge_id' => $charge->id,
            'provider_environment' => 'production',
            'provider_account_id' => '2002',
            'provider_payment_id' => 'PAYMENT123',
        ]);
        $this->assertSame('paid', $charge->fresh()->status);
    }

    public function test_production_webhook_settles_preexisting_order_after_organization_is_blocked(): void
    {
        $this->productionMode();
        config(['mercadopago.production_organization_ids' => []]);
        [$operation, $charge] = $this->checkoutOperation();
        $this->organization->forceFill(['mercadopago_checkout_blocked' => true])->save();
        $this->fakeOrder($this->remoteOrder($operation, [
            'status' => 'processed',
            'status_detail' => 'accredited',
            'transactions' => ['payments' => [$this->accreditedPayment()]],
        ]));

        $event = $this->processOrder(identity: 'production-blocked-after-order', metadata: [
            'external_reference' => $operation->id,
        ]);

        $this->assertSame('processed', $event->status, $event->last_error ?? '');
        $this->assertSame(1, $event->attempts);
        $this->assertNull($event->last_error);
        $this->assertDatabaseHas('payments', [
            'charge_id' => $charge->id,
            'provider_environment' => 'production',
            'provider_payment_id' => 'PAYMENT123',
        ]);
        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertSame(0, $charge->fresh()->load('payments')->balanceCents());
        $this->assertTrue($this->organization->fresh()->mercadopago_checkout_blocked);
    }

    public function test_non_uuid_checkout_reference_is_ignored_before_any_provider_request(): void
    {
        [$operation, $charge] = $this->checkoutOperation();
        $subscription = $this->manualSubscription();
        $chargeBefore = $charge->fresh()->attributesToArray();
        $subscriptionBefore = $subscription->fresh()->attributesToArray();

        $event = $this->processOrder(metadata: ['external_reference' => 'ext_ref_1234']);
        app(MercadoPagoEventProcessor::class)->process($event->id);

        $event->refresh();
        $this->assertSame('ignored', $event->status);
        $this->assertSame('unrelated_checkout_reference', $event->payload['result']);
        $this->assertSame('ext_ref_1234', $event->payload['data']['external_reference']);
        $this->assertSame(1, $event->attempts);
        $this->assertNotNull($event->processed_at);
        $this->assertNull($event->last_error);
        Http::assertNothingSent();
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame($chargeBefore, $operation->charge->fresh()->attributesToArray());
        $this->assertSame($subscriptionBefore, $subscription->fresh()->attributesToArray());
    }

    public function test_uuid_checkout_reference_continues_to_remote_order_lookup(): void
    {
        [$operation] = $this->checkoutOperation();
        $this->fakeOrder($this->remoteOrder($operation));

        $event = $this->processOrder(metadata: ['external_reference' => $operation->id]);

        $this->assertSame('processed', $event->status, $event->last_error ?? '');
        Http::assertSent(fn (Request $request) => parse_url($request->url(), PHP_URL_PATH) === '/v1/orders/ORDER1');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_missing_checkout_reference_continues_to_remote_order_lookup(): void
    {
        [$operation] = $this->checkoutOperation();
        $this->fakeOrder($this->remoteOrder($operation));

        $event = $this->processOrder();

        $this->assertSame('processed', $event->status, $event->last_error ?? '');
        Http::assertSent(fn (Request $request) => parse_url($request->url(), PHP_URL_PATH) === '/v1/orders/ORDER1');
        $this->assertArrayNotHasKey('external_reference', $event->payload['data']);
    }

    public function test_webhook_errors_without_accept_are_json_and_never_redirect(): void
    {
        $invalidSignature = $this->rawWebhook(['type' => 'order', 'data' => ['id' => 'ORDER1']], 'bad-signature');
        $invalidSignature->assertUnauthorized()->assertHeader('content-type', 'application/json');
        $invalidPayload = $this->rawWebhook(['id' => 'event-order-1', 'type' => 'order', 'data' => []]);
        $invalidPayload->assertStatus(422)->assertHeader('content-type', 'application/json');
        $invalidTopic = $this->signedWebhook(['type' => 'unsupported']);
        $invalidTopic->assertStatus(422)->assertHeader('content-type', 'application/json');
        foreach ([$invalidSignature, $invalidPayload, $invalidTopic] as $response) {
            $this->assertNotSame(302, $response->getStatusCode());
        }
    }

    #[DataProvider('nonAccreditedStates')]
    public function test_non_accredited_order_states_never_create_payment(string $status, ?string $detail): void
    {
        [$operation] = $this->checkoutOperation();
        $this->fakeOrder($this->remoteOrder($operation, ['status' => $status, 'status_detail' => $detail]));

        $event = $this->processOrder();

        $this->assertSame('processed', $event->status, $event->last_error ?? '');
        $this->assertDatabaseCount('payments', 0);
    }

    public static function nonAccreditedStates(): array
    {
        return collect(['created', 'processing', 'action_required', 'failed', 'canceled', 'expired'])
            ->mapWithKeys(fn (string $status) => [$status => [$status, $status === 'processed' ? 'accredited' : null]])->all();
    }

    #[DataProvider('invalidOrderCorrelations')]
    public function test_invalid_order_correlation_fails_closed_without_payment(array $orderOverride, ?string $operationOverride, string $error): void
    {
        [$operation] = $this->checkoutOperation();
        $remote = $this->remoteOrder($operation, $orderOverride);
        if ($operationOverride === 'resource') {
            $operation->update(['provider_resource_id' => 'OTHER_ORDER']);
        } elseif ($operationOverride === 'account') {
            $operation->update(['provider_account_id' => '9999']);
        }
        $this->fakeOrder($remote);

        $event = $this->processOrder();

        $this->assertSame($error, $event->last_error);
        $this->assertDatabaseCount('payments', 0);
    }

    public static function invalidOrderCorrelations(): array
    {
        return [
            'unknown reference' => [['external_reference' => (string) Str::uuid()], null, 'unknown_checkout_reference'],
            'provider resource' => [[], 'resource', 'checkout_order_mismatch'],
            'operation account' => [[], 'account', 'unknown_checkout_reference'],
            'remote account' => [['user_id' => '9999'], null, 'provider_account_mismatch'],
            'live resource' => [['live_mode' => true], null, 'live_resource_rejected'],
            'amount' => [['total_amount' => '130.00'], null, 'amount_or_currency_mismatch'],
            'currency' => [['currency' => 'USD'], null, 'amount_or_currency_mismatch'],
        ];
    }

    public function test_missing_simulator_order_is_ignored_without_retry_or_payment(): void
    {
        Http::fake(fn (Request $request) => match (parse_url($request->url(), PHP_URL_PATH)) {
            '/users/me' => Http::response(['id' => 1001, 'live_mode' => false]),
            '/v1/orders/SIMULATED123' => Http::response(['error' => 'not_found'], 404),
            default => Http::response([], 500),
        });

        $event = $this->processOrder('SIMULATED123', metadata: ['external_reference' => (string) Str::uuid()]);

        $this->assertSame('ignored', $event->status);
        $this->assertSame('provider_order_not_found', $event->payload['result']);
        $this->assertNull($event->last_error);
        $this->assertNotNull($event->processed_at);
        $this->assertSame(1, $event->attempts);
        $this->assertDatabaseCount('payments', 0);
    }

    #[DataProvider('invalidSimulatorOrderErrors')]
    public function test_invalid_simulator_order_id_is_ignored_once_without_payment(array $providerError): void
    {
        Http::fake(fn (Request $request) => match (parse_url($request->url(), PHP_URL_PATH)) {
            '/users/me' => Http::response(['id' => 1001, 'live_mode' => false]),
            '/v1/orders/123456' => Http::response($providerError, 400),
            default => Http::response([], 500),
        });

        $event = $this->processOrder('123456');
        app(MercadoPagoEventProcessor::class)->process($event->id);

        $event->refresh();
        $this->assertSame('ignored', $event->status);
        $this->assertSame('provider_order_invalid_or_simulated', $event->payload['result']);
        $this->assertNotNull($event->processed_at);
        $this->assertSame(1, $event->attempts);
        $this->assertNull($event->last_error);
        $this->assertDatabaseCount('payments', 0);
    }

    public static function invalidSimulatorOrderErrors(): array
    {
        return [
            'top-level code' => [['code' => 'invalid_path_param', 'message' => 'Invalid order id', 'status' => 400]],
            'top-level error code' => [['error_code' => 'invalid_path_param']],
            'top-level error' => [['error' => 'invalid_path_param']],
            'cause code' => [['error' => 'bad_request',
                'cause' => [['code' => 'invalid_path_param', 'description' => 'Invalid order id']]]],
        ];
    }

    public function test_other_order_http_400_remains_retryable_failure(): void
    {
        Http::fake(fn (Request $request) => match (parse_url($request->url(), PHP_URL_PATH)) {
            '/users/me' => Http::response(['id' => 1001, 'live_mode' => false]),
            '/v1/orders/ORDER1' => Http::response(['code' => 'invalid_status', 'message' => 'Different provider error'], 400),
            default => Http::response([], 500),
        });

        $event = $this->processOrder();

        $this->assertSame('failed', $event->status);
        $this->assertStringStartsWith('provider_http_400', $event->last_error);
        $this->assertArrayNotHasKey('result', $event->payload);
        $this->assertNull($event->processed_at);
        $this->assertSame(1, $event->attempts);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_processed_accredited_order_creates_one_provider_payment_and_settles_manual_charge_only(): void
    {
        [$operation, $charge] = $this->checkoutOperation();
        $subscription = $this->manualSubscription();
        $before = $subscription->fresh()->attributesToArray();
        $this->fakeOrder($this->remoteOrder($operation, ['status' => 'processed', 'status_detail' => 'accredited',
            'transactions' => ['payments' => [$this->accreditedPayment()]]]));

        $first = $this->processOrder(identity: 'event-one', metadata: ['external_reference' => $operation->id]);
        $second = $this->processOrder(identity: 'event-two');

        $this->assertSame('processed', $first->status, $first->last_error ?? '');
        $this->assertSame('processed', $second->status, $second->last_error ?? '');
        $this->assertDatabaseCount('payments', 1);
        $payment = Payment::sole();
        $this->assertSame('provider', $payment->origin);
        $this->assertSame('PAYMENT123', $payment->provider_payment_id);
        $this->assertSame('approved', $payment->provider_status);
        $this->assertSame('129.00', $payment->amount);
        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertSame($before, $subscription->fresh()->attributesToArray());
    }

    public function test_created_then_processed_creates_payment_only_after_accreditation(): void
    {
        [$operation] = $this->checkoutOperation();
        $remote = $this->remoteOrder($operation);
        $this->fakeOrder($remote);
        $this->processOrder(identity: 'created-event');
        $this->assertDatabaseCount('payments', 0);

        $remote['status'] = 'processed';
        $remote['status_detail'] = 'accredited';
        $remote['transactions'] = ['payments' => [$this->accreditedPayment()]];
        $this->fakeOrder($remote);
        $event = $this->processOrder(identity: 'processed-event');
        $this->assertSame('processed', $event->status, $event->last_error ?? '');
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_multiple_accredited_transactions_are_held_for_review(): void
    {
        [$operation] = $this->checkoutOperation();
        $second = $this->accreditedPayment();
        $second['id'] = 'PAYMENT456';
        $this->fakeOrder($this->remoteOrder($operation, ['status' => 'processed', 'status_detail' => 'accredited',
            'transactions' => ['payments' => [$this->accreditedPayment(), $second]]]));

        $event = $this->processOrder();

        $this->assertSame('ambiguous_checkout_payments', $event->last_error);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_subscription_partial_waits_and_full_settlement_applies_coverage_once(): void
    {
        $subscription = $this->manualSubscription();
        [$firstOperation, $charge] = $this->checkoutOperation('subscription', $subscription, '50.00');
        $this->fakeOrder($this->remoteOrder($firstOperation, ['total_amount' => '50.00', 'status' => 'processed', 'status_detail' => 'accredited',
            'transactions' => ['payments' => [$this->accreditedPayment(['amount' => '50.00', 'paid_amount' => '50.00'])]]]));
        $this->processOrder(identity: 'partial');
        $this->assertNull($subscription->fresh()->paid_through);

        [$secondOperation] = $this->operationForCharge($charge, '79.00', 'ORDER2');
        $this->fakeOrder($this->remoteOrder($secondOperation, ['id' => 'ORDER2', 'total_amount' => '79.00', 'status' => 'processed', 'status_detail' => 'accredited',
            'transactions' => ['payments' => [$this->accreditedPayment(['id' => 'PAYMENT456', 'amount' => '79.00', 'paid_amount' => '79.00'])]]]));
        $this->processOrder('ORDER2', 'final');
        $covered = $subscription->fresh()->paid_through;
        $this->assertNotNull($covered);
        $this->processOrder('ORDER2', 'final-repeat');
        $this->assertTrue($covered->eq($subscription->fresh()->paid_through));
        $this->assertDatabaseCount('payments', 2);
    }

    private function signedWebhook(array $overrides = [])
    {
        return $this->rawWebhook(array_replace_recursive(['id' => 'event-order-1', 'type' => 'order', 'action' => 'order.processed',
            'data' => ['id' => 'ORDER1'], 'sensitive' => 'never-persist'], $overrides));
    }

    private function rawWebhook(array $body, ?string $signature = null)
    {
        $id = 'ORDER1';
        $hash = hash_hmac('sha256', 'id:ORDER1;request-id:request123;ts:100;', config('mercadopago.webhook_secret'));
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_REQUEST_ID' => 'request123',
            'HTTP_X_SIGNATURE' => $signature ?? 'ts=100,v1='.$hash];

        return $this->call('POST', '/webhooks/mercadopago?data.id='.$id, [], [], [], $server, json_encode($body));
    }

    private function checkoutOperation(string $kind = 'manual', ?Subscription $subscription = null, string $amount = '129.00'): array
    {
        $charge = $this->organization->charges()->create(['subscription_id' => $subscription?->id, 'kind' => $kind,
            'amount' => '129.00', 'currency' => 'MXN', 'due_date' => now()->toDateString(), 'status' => 'pending', 'concept' => 'Cargo checkout']);

        return $this->operationForCharge($charge, $amount, 'ORDER1');
    }

    private function operationForCharge(Charge $charge, string $amount, string $orderId): array
    {
        $id = (string) Str::uuid();
        $operation = BillingOperation::create(['id' => $id, 'organization_id' => $this->organization->id, 'charge_id' => $charge->id,
            'provider' => 'mercadopago', 'provider_environment' => config('mercadopago.environment'),
            'provider_account_id' => (string) config('mercadopago.account_id'),
            'kind' => BillingOperation::KIND_CREATE_CHECKOUT, 'status' => 'completed', 'idempotency_key' => hash('sha256', $id),
            'provider_resource_id' => $orderId, 'request_data' => ['charge_id' => $charge->id,
                'organization_id' => $this->organization->id, 'amount_cents' => (int) str_replace('.', '', $amount),
                'currency' => 'MXN', 'external_reference' => $id], 'completed_at' => now()]);

        return [$operation, $charge];
    }

    private function remoteOrder(BillingOperation $operation, array $overrides = []): array
    {
        return array_replace(['id' => $operation->provider_resource_id, 'status' => 'created', 'status_detail' => 'ready',
            'external_reference' => $operation->id, 'total_amount' => number_format($operation->request_data['amount_cents'] / 100, 2, '.', ''),
            'currency' => 'MXN', 'user_id' => (string) config('mercadopago.account_id'),
            'live_mode' => config('mercadopago.environment') === 'production', 'transactions' => []], $overrides);
    }

    private function accreditedPayment(array $overrides = []): array
    {
        return array_replace(['id' => 'PAYMENT123', 'status' => 'approved', 'status_detail' => 'accredited',
            'amount' => '129.00', 'paid_amount' => '129.00', 'date_approved' => '2026-10-05T12:00:00Z',
            'date_last_updated' => '2026-10-05T12:00:00Z', 'payment_method' => ['type' => 'credit_card', 'id' => 'visa']], $overrides);
    }

    private function fakeOrder(array $order): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => match (parse_url($request->url(), PHP_URL_PATH)) {
            '/users/me' => Http::response([
                'id' => (int) config('mercadopago.account_id'),
                'live_mode' => config('mercadopago.environment') === 'production',
            ]),
            '/v1/orders/'.$order['id'] => Http::response($order),
            default => Http::response([], 500),
        });
    }

    private function processOrder(string $resource = 'ORDER1', ?string $identity = null, array $metadata = []): BillingEvent
    {
        $event = app(BillingEventInbox::class)->receive('order', $resource, $identity ?? (string) Str::uuid(),
            action: 'order.processed', metadata: $metadata);
        app(MercadoPagoEventProcessor::class)->process($event->id);

        return $event->refresh();
    }

    private function manualSubscription(): Subscription
    {
        $plan = Plan::create(['name' => 'Plan', 'slug' => 'order-plan-'.Str::random(5), 'price' => '129.00',
            'currency' => 'MXN', 'billing_interval' => 'monthly']);

        return $this->organization->subscriptions()->create(['plan_id' => $plan->id, 'is_current' => true,
            'billing_mode' => 'manual', 'status' => 'active', 'starts_at' => now()->subMonth(), 'amount' => '129.00',
            'currency' => 'MXN', 'billing_interval' => 'monthly']);
    }

    private function productionMode(): void
    {
        config([
            'mercadopago.environment' => 'production',
            'mercadopago.credential_type' => 'production',
            'mercadopago.account_id' => '2002',
            'mercadopago.access_token' => 'APP_USR-fake-production-token',
            'mercadopago.production_organization_ids' => [$this->organization->id],
            'mercadopago.checkout_enabled' => false,
        ]);
    }
}
