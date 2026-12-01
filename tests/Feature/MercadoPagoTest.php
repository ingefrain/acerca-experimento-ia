<?php

namespace Tests\Feature;

use App\Billing\BillingFailure;
use App\Billing\BillingGateway;
use App\Billing\BillingOperations;
use App\Billing\ProviderHttpFailure;
use App\Billing\ProviderScope;
use App\Jobs\ProcessMercadoPagoEvent;
use App\Models\BillingEvent;
use App\Models\BillingOperation;
use App\Models\BillingPlanVersion;
use App\Models\Charge;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\ClientOperationsQuery;
use App\Services\SubscriptionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MercadoPagoFixtures;
use Tests\TestCase;

class MercadoPagoTest extends TestCase
{
    use MercadoPagoFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 1)->setTime(12, 0));
        $this->billingFixture();
    }

    public function test_gateway_methods_use_fixed_host_auth_and_correct_routes(): void
    {
        $gateway = app(BillingGateway::class);
        $this->assertSame('plan123', $gateway->getPlan('plan123')['id']);
        $this->assertSame('sub123', $gateway->getSubscription('sub123')['id']);
        $this->assertSame('invoice123', $gateway->getAuthorizedPayment('invoice123')['id']);
        $this->assertSame(12345, $gateway->getPayment('12345')['id']);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.mercadopago.com/preapproval/sub123'
            && $request->hasHeader('Authorization', 'Bearer TEST-fake-not-a-credential'));
        $this->expectException(BillingFailure::class);
        $gateway->getPayment('https://evil.invalid/steal');
    }

    #[DataProvider('providerErrorResponses')]
    public function test_gateway_preserves_only_allowlisted_sanitized_provider_error_fields(mixed $body, int $status, array $expected, array $forbidden): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['https://api.mercadopago.com/preapproval' => Http::response($body, $status)]);

        try {
            app(BillingGateway::class)->createSubscription(['card_token_id' => 'never-logged'], 'safe-idempotency-key');
            $this->fail('The provider error must throw.');
        } catch (ProviderHttpFailure $error) {
            $this->assertSame($status, $error->httpStatus);
            $this->assertSame('/preapproval', $error->endpoint);
            foreach ($expected as $value) {
                $this->assertStringContainsString($value, $error->getMessage());
            }
            foreach ($forbidden as $value) {
                $this->assertStringNotContainsString($value, $error->getMessage());
                $this->assertStringNotContainsString($value, json_encode($error->diagnostic));
                $this->assertStringNotContainsString($value, json_encode($error->logContext()));
            }
            $this->assertLessThanOrEqual(500, strlen($error->getMessage()));
        }
        Http::assertSentCount(1);
    }

    public static function providerErrorResponses(): array
    {
        return [
            'message' => [['message' => 'Invalid request', 'ignored' => 'private'], 400, ['provider_http_400', 'message=Invalid request'], ['private']],
            'error' => [['error' => 'bad_request'], 400, ['error=bad_request'], []],
            'cause' => [['status' => 400, 'cause' => [['code' => 'invalid_field', 'description' => 'Field is invalid']]], 400,
                ['status=400', 'invalid_field:Field is invalid'], []],
            'invalid json' => ['not-json', 400, ['provider_http_400'], ['not-json']],
            'empty body' => ['', 400, ['provider_http_400'], []],
            'server error' => [['error' => 'internal_error'], 500, ['provider_http_500', 'error=internal_error'], []],
            'top-level provider codes' => [['code' => 'invalid_path_param', 'error_code' => 'path_error', 'type' => 'validation',
                'message' => 'Invalid order id', 'status' => 400], 400,
                ['provider_http_400', 'code=invalid_path_param', 'error_code=path_error', 'type=validation',
                    'message=Invalid order id', 'status=400'], []],
            'sensitive new fields' => [['code' => 'buyer@example.test', 'error_code' => 'Bearer APP_USR-secret',
                'type' => 'TEST-fake-not-a-credential', 'message' => 'card_token_id=abcdef1234567890abcdef1234567890'], 400,
                ['code=[redacted-email]', 'error_code=Bearer [redacted]', 'type=[redacted-credential]',
                    'card_token_id=[redacted]'],
                ['buyer@example.test', 'APP_USR-secret', 'TEST-fake-not-a-credential', 'abcdef1234567890abcdef1234567890']],
            'sensitive fields' => [['message' => 'buyer@example.test card_token_id=abcdef1234567890abcdef1234567890 TEST-secret',
                'access_token' => 'TEST-must-never-appear', 'cause' => [['code' => 'invalid_token',
                    'description' => 'Authorization: Bearer APP_USR-secret']]], 400,
                ['[redacted-email]', 'card_token_id=[redacted]', '[redacted-credential]', 'Authorization=[redacted]'],
                ['buyer@example.test', 'abcdef1234567890abcdef1234567890', 'TEST-secret', 'APP_USR-secret', 'must-never-appear']],
        ];
    }

    #[DataProvider('historicalProviderErrors')]
    public function test_historical_provider_errors_remain_explicit_and_safe(array $body, int $status,
        array $expectedDiagnostic, array $expectedSummary): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['https://api.mercadopago.com/preapproval' => Http::response($body + [
            'ignored_raw_body' => [
                'access_token' => 'TEST-historical-secret',
                'authorization' => 'Bearer APP_USR-historical-secret',
                'email' => 'historical@example.test',
                'card_token_id' => 'abcdef1234567890abcdef1234567890',
            ],
        ], $status)]);

        try {
            app(BillingGateway::class)->createSubscription(['card_token_id' => 'never-logged'], 'historical-error-test');
            $this->fail('The provider error must throw.');
        } catch (ProviderHttpFailure $error) {
            $this->assertSame('provider_http_'.$status, $error->publicCode());
            foreach ($expectedDiagnostic as $field => $value) {
                $this->assertSame($value, $error->diagnostic[$field] ?? null);
                $this->assertSame($value, $error->logContext()[$field] ?? null);
            }
            foreach ($expectedSummary as $value) {
                $this->assertStringContainsString($value, $error->getMessage());
            }
            $serialized = json_encode([$error->diagnostic, $error->logContext(), $error->getMessage()]);
            foreach (['TEST-historical-secret', 'APP_USR-historical-secret', 'historical@example.test',
                'abcdef1234567890abcdef1234567890', 'Bearer APP_USR', 'ignored_raw_body'] as $secret) {
                $this->assertStringNotContainsString($secret, $serialized);
            }
            $this->assertLessThanOrEqual(500, strlen($error->getMessage()));
        }
        Http::assertSentCount(1);
    }

    public static function historicalProviderErrors(): array
    {
        return [
            'policy unauthorized' => [[
                'code' => 'PA_UNAUTHORIZED_RESULT_FROM_POLICIES',
                'message' => 'At least one policy returned UNAUTHORIZED.',
                'status' => 403,
            ], 403, [
                'code' => 'PA_UNAUTHORIZED_RESULT_FROM_POLICIES',
                'message' => 'At least one policy returned UNAUTHORIZED.',
                'status' => '403',
            ], ['code=PA_UNAUTHORIZED_RESULT_FROM_POLICIES', 'message=At least one policy returned UNAUTHORIZED.', 'status=403']],
            'forbidden' => [[
                'error' => 'forbidden',
                'message' => 'Forbidden',
                'status' => 403,
            ], 403, [
                'error' => 'forbidden',
                'message' => 'Forbidden',
                'status' => '403',
            ], ['error=forbidden', 'message=Forbidden', 'status=403']],
            'authorization error type' => [[
                'error_code' => 'SOME_SAFE_CODE',
                'type' => 'authorization_error',
            ], 400, [
                'error_code' => 'SOME_SAFE_CODE',
                'type' => 'authorization_error',
            ], ['error_code=SOME_SAFE_CODE', 'type=authorization_error']],
        ];
    }

    public function test_detailed_400_is_persisted_as_failed_and_never_retried_destructively(): void
    {
        $this->operation->delete();
        $key = (string) Str::uuid();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.mercadopago.com/users/me' => Http::response(['id' => 1001, 'live_mode' => false]),
            'https://api.mercadopago.com/preapproval' => Http::response([
                'error' => 'bad_request', 'message' => 'Invalid payer buyer@example.test',
                'cause' => [['code' => 'invalid_payer', 'description' => 'card_token_id=abcdef1234567890abcdef1234567890']],
            ], 400),
        ]);

        foreach ([1, 2] as $attempt) {
            try {
                app(BillingOperations::class)->start($this->organization, $this->version, 'buyer@example.test', 'ephemeral-test-token', $key);
            } catch (BillingFailure $error) {
                $this->assertSame('provider_http_400', $error->getMessage());
            }
        }

        $operation = BillingOperation::where('idempotency_key', $key)->firstOrFail();
        $this->assertSame('failed', $operation->status);
        $this->assertSame(1, $operation->attempts);
        $this->assertStringContainsString('error=bad_request', $operation->last_error);
        $this->assertStringContainsString('invalid_payer', $operation->last_error);
        $this->assertStringNotContainsString('buyer@example.test', $operation->last_error);
        $this->assertStringNotContainsString('abcdef1234567890abcdef1234567890', $operation->last_error);
        $this->assertSame(1, Http::recorded(fn ($request) => $request->url() === 'https://api.mercadopago.com/preapproval')->count());
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_plan_sync_is_explicit_versioned_and_idempotent_with_thirty_day_trial(): void
    {
        $plan = Plan::create(['name' => 'Anual', 'slug' => 'annual-mp', 'billing_interval' => 'yearly', 'price' => '4990.00', 'currency' => 'MXN']);
        $service = app(BillingOperations::class);
        $first = $service->syncPlan($plan, true);
        $again = $service->syncPlan($plan, true);
        $this->assertSame($first->id, $again->id);
        $this->assertSame('completed', $first->status);
        $this->assertSame(30, $first->planVersion->trial_days);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['auto_recurring']['frequency'] === 12
            && $request['auto_recurring']['free_trial'] === ['frequency' => 30, 'frequency_type' => 'days']);
        config(['mercadopago.trial_days' => 45]);
        $this->assertSame(30, $first->planVersion->fresh()->trial_days);
        $plan->update(['price' => '5990.00']);
        $next = $service->syncPlan($plan, true);
        $this->assertSame(2, $next->planVersion->version);
        $this->assertFalse($first->planVersion->fresh()->is_active);
        $this->assertSame('4990.00', $first->planVersion->fresh()->amount);
        $this->assertSame('5990.00', $next->planVersion->amount);
        $this->assertSame(45, $next->planVersion->trial_days);
    }

    public function test_start_creates_operation_but_no_payment_or_premature_commercial_access(): void
    {
        $this->operation->delete();
        $key = (string) Str::uuid();
        $service = app(BillingOperations::class);
        $operation = $service->start($this->organization, $this->version, 'buyer@example.test', 'ephemeral-test-token', $key);
        $this->assertSame('sub123', $operation->provider_resource_id);
        $this->assertSame($operation->id, $service->start($this->organization, $this->version, 'buyer@example.test', 'new-transient-token', $key)->id);
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertStringNotContainsString('token', json_encode($operation->fresh()->toArray()));
        $this->assertStringNotContainsString('buyer@', json_encode($operation->fresh()->toArray()));
        Http::assertSentCount(3); // Two account checks; exactly one subscription POST.
    }

    public function test_final_preapproval_payload_uses_literal_test_email_without_payer_or_buyer_ids(): void
    {
        $this->operation->delete();
        config(['mercadopago.preapproval_diagnostic.organization_id' => $this->organization->id]);
        $email = 'test_payer_123456@testuser.com';

        $operation = app(BillingOperations::class)->start(
            $this->organization,
            $this->version,
            $email,
            'ephemeral-test-token',
            (string) Str::uuid(),
        );

        Http::assertSent(function ($request) use ($email, $operation) {
            if ($request->url() !== 'https://api.mercadopago.com/preapproval') {
                return false;
            }

            return $request['payer_email'] === $email
                && $request['external_reference'] === $operation->id
                && $request['preapproval_plan_id'] === 'plan123'
                && ! isset($request['payer_id'])
                && ! isset($request['buyerTestUserId'])
                && ! in_array('3719394376', $request->data(), true)
                && isset($request['card_token_id']);
        });
        $debug = session('mercadopago_payload_debug');
        $this->assertSame($email, $debug['payer_email']);
        $this->assertSame(30, $debug['payer_email_length']);
        $this->assertTrue($debug['payer_email_contains_at']);
        $this->assertFalse($debug['payer_email_is_numeric']);
        $this->assertTrue($debug['payer_email_domain_is_testuser']);
        $this->assertFalse($debug['payer_id_present']);
        $this->assertFalse($debug['buyer_test_user_id_present']);
        $this->assertFalse($debug['known_buyer_id_outside_payer_email']);
    }

    public function test_preapproval_payload_precheck_logs_only_sanitized_metadata_and_blocks_buyer_id(): void
    {
        $this->operation->delete();
        config(['mercadopago.preapproval_diagnostic.organization_id' => $this->organization->id]);
        Log::spy();

        try {
            app(BillingOperations::class)->start(
                $this->organization,
                $this->version,
                '3719394376',
                'ephemeral-test-token',
                (string) Str::uuid(),
            );
            $this->fail('A known buyer ID must be blocked before the provider POST.');
        } catch (BillingFailure $error) {
            $this->assertSame('preapproval_payload_precheck_failed', $error->getMessage());
        }

        Http::assertNotSent(fn ($request) => $request->url() === 'https://api.mercadopago.com/preapproval');
        Log::shouldHaveReceived('info')->withArgs(function ($message, $context) {
            $serialized = json_encode($context);

            return $message === 'Mercado Pago sandbox preapproval payload precheck'
                && $context['payer_email_length'] === 10
                && $context['payer_email_is_numeric'] === true
                && $context['payer_email_equals_buyer1_id'] === true
                && $context['payer_id_present'] === false
                && ! str_contains($serialized, '3719394376')
                && ! str_contains($serialized, 'ephemeral-test-token');
        })->once();
    }

    public function test_signed_webhook_is_durable_and_replay_deduplicates_without_http(): void
    {
        Queue::fake();
        $this->signedWebhook()->assertOk();
        $this->signedWebhook()->assertOk();
        $this->assertDatabaseCount('billing_events', 1);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
        $event = BillingEvent::firstOrFail();
        $this->assertSame('received', $event->status);
        $this->assertStringNotContainsString('secret-payload', json_encode($event->payload));
        Queue::assertPushed(ProcessMercadoPagoEvent::class, fn ($job) => $job->eventId === $event->id && $job->connection === 'billing_database');
    }

    public function test_checkout_kill_switch_does_not_disable_signed_webhook_ingress(): void
    {
        config(['mercadopago.checkout_enabled' => false]);
        Queue::fake();

        $this->signedWebhook()->assertOk();

        $this->assertDatabaseCount('billing_events', 1);
        Queue::assertPushed(ProcessMercadoPagoEvent::class);
        Http::assertNothingSent();
    }

    public function test_webhook_signature_rejects_missing_invalid_or_mismatched_data(): void
    {
        $this->postJson('/webhooks/mercadopago?data.id=12345', ['type' => 'payment', 'data' => ['id' => '12345']])->assertUnauthorized();
        $this->signedWebhook(signature: 'ts=100,v1='.str_repeat('0', 64))->assertUnauthorized();
        $this->signedWebhook(bodyId: '999')->assertStatus(400);
        $this->signedWebhook(query: 'data.id=12345&data.id=999')->assertUnauthorized();
        $this->assertDatabaseCount('billing_events', 0);
    }

    public function test_old_legitimate_signature_preserves_uppercase_resource_case(): void
    {
        Queue::fake();
        $this->signedWebhook(id: 'ABCDEF', topic: 'subscription_preapproval')->assertOk();
        $this->assertDatabaseHas('billing_events', ['resource_id' => 'ABCDEF']);
    }

    public function test_order_signature_uses_original_resource_case_with_automatic_webhook_query_shape(): void
    {
        Queue::fake();
        $id = 'ORDTST01M4CQA3C20GNYKY9CQMB3YTFE';

        $this->signedWebhook(
            id: $id,
            topic: 'order',
            query: 'data.external_reference=09713cb1-76bb-43f2-b767-10890d40a028&data.id='.$id.'&type=order',
        )->assertOk();

        $this->assertDatabaseHas('billing_events', ['topic' => 'order', 'resource_id' => $id]);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_order_signature_accepts_lowercase_manifest_and_preserves_original_resource_id(): void
    {
        Queue::fake();
        Log::spy();
        $id = 'ORDTST01M4D29ZBVNWRQ5TAA3PXQQZ71';
        $lowercaseManifestHash = hash_hmac(
            'sha256',
            'id:'.strtolower($id).';request-id:request123;ts:100;',
            config('mercadopago.webhook_secret'),
        );

        $this->signedWebhook(
            id: $id,
            topic: 'order',
            signature: 'ts=100,v1='.$lowercaseManifestHash,
            query: 'data.external_reference=09713cb1-76bb-43f2-b767-10890d40a028&data.id='.$id.'&type=order',
            bodyOverrides: ['id' => 'automatic-lowercase-event'],
        )->assertOk();

        $this->assertDatabaseHas('billing_events', ['topic' => 'order', 'resource_id' => $id]);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
        Log::shouldHaveReceived('info')->withArgs(function ($message, $context) {
            return $message === 'billing.webhook_signature_debug'
                && $context['result'] === 'valid'
                && $context['matches_with_received_request_id'] === false
                && $context['matches_lowercase_id'] === true
                && $context['matched_variant'] === 'lowercase'
                && $context['signature_valid'] === true;
        })->once();
    }

    public function test_non_order_webhook_cannot_use_lowercase_signature_fallback(): void
    {
        Queue::fake();
        $id = 'PAYMENTABC123';
        $lowercaseManifestHash = hash_hmac(
            'sha256',
            'id:'.strtolower($id).';request-id:request123;ts:100;',
            config('mercadopago.webhook_secret'),
        );

        $this->signedWebhook(
            id: $id,
            topic: 'payment',
            signature: 'ts=100,v1='.$lowercaseManifestHash,
            query: 'data.id='.$id.'&type=order',
        )->assertUnauthorized();

        $this->assertDatabaseCount('billing_events', 0);
    }

    public function test_order_lowercase_signature_requires_exact_request_id(): void
    {
        Queue::fake();
        $id = 'ORDERREQUESTID';
        $lowercaseManifestHash = hash_hmac(
            'sha256',
            'id:'.strtolower($id).';request-id:signed-request;ts:100;',
            config('mercadopago.webhook_secret'),
        );

        $this->signedWebhook(
            id: $id,
            topic: 'order',
            signature: 'ts=100,v1='.$lowercaseManifestHash,
            requestId: 'different-request',
        )->assertUnauthorized();

        $this->assertDatabaseCount('billing_events', 0);
    }

    public function test_order_lowercase_signature_preserves_exact_query_body_id_guard(): void
    {
        Queue::fake();
        $id = 'ORDERQUERYBODY';
        $lowercaseManifestHash = hash_hmac(
            'sha256',
            'id:'.strtolower($id).';request-id:request123;ts:100;',
            config('mercadopago.webhook_secret'),
        );

        $this->signedWebhook(
            id: $id,
            topic: 'order',
            signature: 'ts=100,v1='.$lowercaseManifestHash,
            bodyId: 'ORDEROTHERBODY',
        )->assertStatus(400);

        $this->assertDatabaseCount('billing_events', 0);
    }

    public function test_webhook_signature_debug_safely_distinguishes_simulator_and_automatic_shapes(): void
    {
        Queue::fake();
        Log::spy();
        $simulatorId = 'ORDSIM01M4CQA3C20GNYKY9CQMB3YTFE';
        $automaticId = 'ORDAUTO01M4CW9WE3BA5NK56W1YBM728T';
        $automaticRequestId = '2066ca19-c6f1-498a-be75-1923005edd06';
        $automaticHash = hash_hmac(
            'sha256',
            'id:'.strtolower($automaticId).';request-id:'.$automaticRequestId.';ts:100;',
            config('mercadopago.webhook_secret'),
        );

        $this->signedWebhook(id: $simulatorId, topic: 'order', bodyOverrides: [
            'id' => 'simulator-event',
            'action' => 'order.processed',
            'application_id' => 3560031155902523,
            'user_id' => 358936103,
            'live_mode' => true,
        ])->assertOk();
        $this->signedWebhook(
            id: $automaticId,
            topic: 'order',
            signature: 'ts=100,v1='.$automaticHash,
            query: 'data.external_reference=09713cb1-76bb-43f2-b767-10890d40a028&data.id='.$automaticId.'&type=order',
            requestId: $automaticRequestId,
            bodyOverrides: [
                'id' => 'automatic-event',
                'action' => 'order.processed',
                'application_id' => 3560031155902523,
                'user_id' => 3719502128,
                'live_mode' => false,
            ],
        )->assertOk();

        Log::shouldHaveReceived('info')->withArgs(function ($message, $context) use ($simulatorId) {
            return $message === 'billing.webhook_signature_debug'
                && $context['result'] === 'valid'
                && $context['query_data_id'] === $simulatorId
                && $context['body_data_id'] === $simulatorId
                && $context['query_body_id_match'] === true
                && $context['action'] === 'order.processed'
                && $context['type'] === 'order'
                && $context['live_mode'] === true
                && $context['application_id'] === '3560031155902523'
                && $context['user_id'] === '358936103'
                && $context['request_id_present'] === true
                && $context['matched_variant'] === 'original'
                && $context['matches_lowercase_id'] === null
                && $context['signature_valid'] === true;
        })->once();
        Log::shouldHaveReceived('info')->withArgs(function ($message, $context) use ($automaticHash, $automaticId, $automaticRequestId) {
            $serialized = json_encode($context);

            return $message === 'billing.webhook_signature_debug'
                && $context['result'] === 'valid'
                && $context['query_data_id'] === $automaticId
                && $context['body_data_id'] === $automaticId
                && $context['request_id_length'] === strlen($automaticRequestId)
                && $context['request_id_hash'] === hash('sha256', $automaticRequestId)
                && $context['manifest_pairs'] === ['id', 'request-id', 'ts']
                && $context['application_id'] === '3560031155902523'
                && $context['user_id'] === '3719502128'
                && $context['live_mode'] === false
                && $context['received_v1_prefix'] === substr($automaticHash, 0, 12)
                && $context['computed_v1_prefix'] === substr($automaticHash, 0, 12)
                && $context['matches_with_received_request_id'] === false
                && $context['matches_without_request_id'] === false
                && $context['matches_lowercase_id'] === true
                && $context['matched_variant'] === 'lowercase'
                && strlen($context['received_v1_prefix']) === 12
                && strlen($context['computed_v1_prefix']) === 12
                && strlen($context['manifest_hash']) === 64
                && ! str_contains($serialized, $automaticHash)
                && ! str_contains($serialized, config('mercadopago.webhook_secret'))
                && ! str_contains($serialized, 'secret-payload')
                && ! str_contains(strtolower($serialized), 'authorization');
        })->once();
    }

    public function test_webhook_signature_debug_identifies_missing_request_id_without_accepting_it(): void
    {
        Queue::fake();
        Log::spy();
        $id = 'ORDWITHOUTREQUESTID';
        $hash = hash_hmac('sha256', 'id:'.$id.';ts:100;', config('mercadopago.webhook_secret'));

        $this->withHeaders(['x-signature' => 'ts=100,v1='.$hash])
            ->postJson('/webhooks/mercadopago?data.id='.$id, [
                'id' => 'event-without-request-id',
                'type' => 'order',
                'action' => 'order.processed',
                'data' => ['id' => $id],
            ])->assertUnauthorized();

        Log::shouldHaveReceived('info')->withArgs(function ($message, $context) use ($id) {
            return $message === 'billing.webhook_signature_debug'
                && $context['result'] === 'request_id_missing'
                && $context['query_data_id'] === $id
                && $context['body_data_id'] === $id
                && $context['request_id_present'] === false
                && $context['request_id_length'] === 0
                && $context['request_id_hash'] === null
                && $context['ts'] === '100'
                && strlen($context['received_v1_prefix']) === 12
                && $context['matches_without_request_id'] === true
                && $context['matches_with_received_request_id'] === null
                && $context['matched_variant'] === null
                && $context['signature_valid'] === false;
        })->once();
        $this->assertDatabaseCount('billing_events', 0);
    }

    public function test_webhook_signature_parser_accepts_pair_order_and_spaces_and_reports_hmac_mismatch(): void
    {
        Queue::fake();
        $id = 'ORDERSPACES';
        $hash = hash_hmac('sha256', 'id:'.$id.';request-id:request123;ts:100;', config('mercadopago.webhook_secret'));

        $this->signedWebhook(id: $id, topic: 'order', signature: ' v1='.$hash.' , ts=100 ')->assertOk();

        Log::spy();
        $this->signedWebhook(id: 'ORDERBADHMAC', topic: 'order', signature: 'ts=100,v1='.str_repeat('0', 64))->assertUnauthorized();
        Log::shouldHaveReceived('info')->withArgs(function ($message, $context) {
            $serialized = json_encode($context);

            return $message === 'billing.webhook_signature_debug'
                && $context['result'] === 'hmac_mismatch'
                && $context['signature_valid'] === false
                && $context['matches_with_received_request_id'] === false
                && $context['matches_lowercase_id'] === false
                && $context['matched_variant'] === null
                && strlen($context['received_v1_prefix']) === 12
                && strlen($context['computed_v1_prefix']) === 12
                && ! str_contains($serialized, str_repeat('0', 64))
                && ! str_contains($serialized, config('mercadopago.webhook_secret'));
        })->once();
    }

    public function test_webhook_signature_debug_never_logs_unvalidated_signature_or_payload_sentinels(): void
    {
        Log::spy();
        $id = 'ORDERSANITIZED';
        $sentinels = [
            'APP_USR-private-sentinel',
            'TEST-private-sentinel',
            'buyer@example.test',
            '4111111111111111',
            'cvv-private-sentinel',
            'card-token-private-sentinel',
            'Bearer private-authorization',
        ];

        $this->withHeaders([
            'x-request-id' => 'request123',
            'x-signature' => 'ts=100,v1='.$sentinels[0],
            'Authorization' => $sentinels[6],
        ])->postJson('/webhooks/mercadopago?data.id='.$id.'&type=order', [
            'id' => 'event-sanitized',
            'type' => 'order',
            'action' => 'order.processed',
            'data' => ['id' => $id, 'email' => $sentinels[2]],
            'access_token' => $sentinels[1],
            'pan' => $sentinels[3],
            'cvv' => $sentinels[4],
            'card_token_id' => $sentinels[5],
        ])->assertUnauthorized();

        Log::shouldHaveReceived('info')->withArgs(function ($message, $context) use ($sentinels) {
            $serialized = json_encode($context);
            $expectedKeys = [
                'action', 'application_id', 'body_data_id', 'computed_v1_prefix', 'live_mode',
                'manifest_hash', 'manifest_pairs', 'matched_variant', 'matches_lowercase_id', 'matches_with_received_request_id',
                'matches_without_request_id', 'query_body_id_match', 'query_data_id', 'received_v1_prefix',
                'request_id_format_valid', 'request_id_hash', 'request_id_length', 'request_id_present',
                'result', 'signature_length', 'signature_present', 'signature_valid', 'ts', 'type', 'user_id',
            ];
            $actualKeys = array_keys($context);
            sort($actualKeys);
            sort($expectedKeys);

            return $message === 'billing.webhook_signature_debug'
                && $context['result'] === 'signature_v1_invalid'
                && $context['received_v1_prefix'] === null
                && $actualKeys === $expectedKeys
                && collect($sentinels)->every(fn ($sentinel) => ! str_contains($serialized, $sentinel));
        })->once();
    }

    public function test_webhook_signature_debug_is_not_emitted_outside_provider_sandbox(): void
    {
        Queue::fake();
        Log::spy();
        config(['mercadopago.environment' => 'production']);

        $this->signedWebhook(id: 'ORDERPRODUCTION', topic: 'order')->assertOk();

        Log::shouldNotHaveReceived('info', ['billing.webhook_signature_debug', \Mockery::any()]);
    }

    public function test_approved_payment_creates_exactly_one_charge_payment_and_renewal_across_topics(): void
    {
        $event = $this->processBillingEvent();
        $this->assertSame('processed', $event->status, $event->last_error ?? '');
        $subscription = Subscription::firstOrFail();
        $this->assertSame('automatic', $subscription->billing_mode);
        $this->assertSame('2026-11-01', $subscription->paid_through->toDateString());
        $this->assertSame('2026-11-11', $subscription->grace_ends_at->toDateString());
        $this->assertSame('approved', Payment::firstOrFail()->provider_status);
        $this->assertSame(0, Charge::firstOrFail()->balanceCents());
        $this->processBillingEvent($event);
        $this->processBillingEvent();
        $invoiceEvent = $this->processBillingEvent($this->billingEvent('subscription_authorized_payment', 'invoice123'));
        $this->assertSame('processed', $invoiceEvent->status, $invoiceEvent->last_error ?? '');
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('charges', 1);
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertSame('2026-11-01', $subscription->fresh()->paid_through->toDateString());
    }

    public function test_twenty_replays_and_late_rejection_do_not_duplicate_or_erase_received_money(): void
    {
        $this->processBillingEvent();
        $coverage = Subscription::firstOrFail()->paid_through;
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->processBillingEvent();
            $this->assertDatabaseCount('payments', 1);
            $this->assertDatabaseCount('charges', 1);
            $this->assertTrue($coverage->equalTo(Subscription::firstOrFail()->paid_through));
            $this->assertSame(0, Charge::firstOrFail()->balanceCents());
        }
        $this->remotePayment['status'] = 'rejected';
        $this->processBillingEvent();
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('approved', Payment::firstOrFail()->provider_status);
        $this->assertTrue($coverage->equalTo(Subscription::firstOrFail()->paid_through));
    }

    #[DataProvider('unreceivedStatuses')]
    public function test_pending_rejected_cancelled_attempts_never_become_payments(string $status): void
    {
        $this->remotePayment['status'] = $status;
        $event = $this->processBillingEvent();
        $this->assertSame('processed', $event->status, $event->last_error ?? '');
        $this->assertSame($status, $event->payload['payment_status']);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public static function unreceivedStatuses(): array
    {
        return [['pending'], ['rejected'], ['cancelled']];
    }

    public function test_delayed_approval_uses_invoice_period_and_never_webhook_arrival_date(): void
    {
        $this->remotePayment['status'] = 'rejected';
        $this->processBillingEvent();
        $this->remotePayment['status'] = 'approved';
        $this->travelTo(now()->addDays(18));
        $this->assertSame('processed', $this->processBillingEvent()->status);
        $this->assertSame('2026-11-01', Subscription::firstOrFail()->paid_through->toDateString());
    }

    public function test_different_payment_or_invoice_for_already_paid_cycle_requires_review_without_renewing_twice(): void
    {
        $this->processBillingEvent();
        $this->remotePayment['id'] = 54321;
        $this->invoice['payment']['id'] = 54321;
        $event = $this->processBillingEvent();
        $this->assertSame('failed', $event->status);
        $this->assertSame('cycle_already_paid_requires_review', $event->last_error);
        $this->invoice['id'] = 'otherinvoice';
        $this->assertSame('failed', $this->processBillingEvent()->status);
        $this->assertDatabaseCount('charges', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    #[DataProvider('tampering')]
    public function test_remote_tampering_does_not_mutate_financial_records(string $resource, string $field, mixed $value): void
    {
        data_set($this->$resource, $field, $value);
        $event = $this->processBillingEvent();
        $this->assertSame('failed', $event->status);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('charges', 0);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public static function tampering(): array
    {
        return [
            ['remotePayment', 'transaction_amount', 1], ['remotePayment', 'currency_id', 'USD'],
            ['remotePayment', 'collector_id', 9001], ['remotePayment', 'live_mode', true],
            ['invoice', 'transaction_amount', 999], ['remoteSubscription', 'collector_id', 9001],
            ['remoteSubscription', 'external_reference', 'ffffffff-ffff-4fff-afff-ffffffffffff'],
            ['remoteSubscription', 'preapproval_plan_id', 'anotherplan'],
            ['remoteSubscription', 'auto_recurring.transaction_amount', 1],
        ];
    }

    #[DataProvider('scopeTampering')]
    public function test_provider_environment_account_scope_isolation(string $field, string $value): void
    {
        $event = $this->billingEvent();
        $event->update([$field => $value]);
        $event = $this->processBillingEvent($event);
        $this->assertSame('provider_scope_mismatch', $event->last_error);
        Http::assertNothingSent();
        $this->assertDatabaseCount('payments', 0);
    }

    public static function scopeTampering(): array
    {
        return [['provider', 'another'], ['provider_environment', 'production'], ['provider_account_id', '999']];
    }

    public function test_wrong_local_tenant_and_reassigned_organization_are_rejected(): void
    {
        $this->processBillingEvent();
        $other = Organization::create(['name' => 'Other', 'slug' => 'other']);
        Subscription::firstOrFail()->update(['organization_id' => $other->id]);
        $event = $this->processBillingEvent();
        $this->assertSame('local_tenant_correlation_mismatch', $event->last_error);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_authorization_without_payment_does_not_activate_and_updates_do_not_extend_access(): void
    {
        $event = $this->processBillingEvent($this->billingEvent('subscription_preapproval', 'sub123'));
        $this->assertSame('processed', $event->status, $event->last_error ?? '');
        $this->assertDatabaseCount('subscriptions', 0);
        $this->processBillingEvent();
        $this->remoteSubscription['status'] = 'paused';
        $this->remoteSubscription['last_modified'] = '2026-10-02T12:00:00Z';
        $this->processBillingEvent($this->billingEvent('subscription_preapproval', 'sub123'));
        $this->assertSame('paused', Subscription::firstOrFail()->provider_status);
        $this->remoteSubscription['status'] = 'authorized';
        $this->remoteSubscription['last_modified'] = '2026-09-29T12:00:00Z';
        $this->processBillingEvent($this->billingEvent('subscription_preapproval', 'sub123'));
        $this->assertSame('paused', Subscription::firstOrFail()->provider_status);
        $this->assertSame('2026-11-01', Subscription::firstOrFail()->paid_through->toDateString());
    }

    public function test_cancellation_stops_future_collection_but_preserves_paid_access(): void
    {
        $this->processBillingEvent();
        $subscription = Subscription::firstOrFail();
        $operation = app(BillingOperations::class)->cancel($subscription);
        $this->assertSame('completed', $operation->status);
        $this->assertTrue($subscription->fresh()->cancel_at_period_end);
        $this->assertSame('2026-11-01', $subscription->fresh()->ends_at->toDateString());
        $this->assertSame('active', app(SubscriptionStatusService::class)->status($this->organization->fresh()));
        $this->travelTo(now()->setDate(2026, 11, 2));
        $this->assertSame('cancelled', app(SubscriptionStatusService::class)->status($this->organization->fresh()));
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_automatic_grace_period_has_same_status_in_service_and_operations_query(): void
    {
        $this->processBillingEvent();
        foreach (['2026-10-20' => 'active', '2026-11-01' => 'past_due', '2026-11-10' => 'past_due', '2026-11-11' => 'expired'] as $date => $status) {
            $this->travelTo(now()->parse($date.' 12:00:00'));
            $this->assertSame($status, app(SubscriptionStatusService::class)->status($this->organization->fresh()));
            $this->assertSame($status, app(ClientOperationsQuery::class)->commercial()->findOrFail($this->organization->id)->effective_status);
        }
    }

    public function test_failure_is_durable_retryable_and_does_not_leak_remote_errors(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['access_token' => 'sensitive-response', 'message' => 'sensitive-response'], 500)]);
        $event = $this->processBillingEvent();
        $this->assertSame('failed', $event->status);
        $this->assertSame('provider_http_500:message=[redacted]', $event->last_error);
        $this->assertStringNotContainsString('sensitive-response', json_encode($event->toArray()));
        Queue::fake();
        $this->travelTo(now()->addHours(2));
        $this->artisan('billing:retry-events')->assertSuccessful();
        Queue::assertPushed(ProcessMercadoPagoEvent::class);
    }

    public function test_plan_webhook_validates_remote_plan(): void
    {
        $event = $this->processBillingEvent($this->billingEvent('subscription_preapproval_plan', 'plan123'));
        $this->assertSame('processed', $event->status, $event->last_error ?? '');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_changed_remote_plan_stops_new_signups_and_explicit_sync_creates_correct_version(): void
    {
        $this->remoteSubscription['auto_recurring']['transaction_amount'] = 1;
        $event = $this->processBillingEvent($this->billingEvent('subscription_preapproval_plan', 'plan123'));
        $this->assertSame('commercial_terms_mismatch', $event->last_error);
        $this->assertFalse($this->version->fresh()->is_active);
        $operation = app(BillingOperations::class)->syncPlan($this->plan);
        $this->assertSame(2, $operation->planVersion->version);
        $this->assertTrue($operation->planVersion->is_active);
        $this->assertSame('499.00', $operation->planVersion->amount);
    }

    public function test_internal_endpoints_require_auth_and_super_admin_and_do_not_flash_card_tokens(): void
    {
        $path = route('admin.mercadopago.show', $this->organization);
        $this->get($path)->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create())->get($path)->assertOk()->assertSee('Tokenizar tarjeta de prueba');
        $this->post(route('admin.mercadopago.start', $this->organization), ['card_token_id' => 'do-not-flash-this-token'])->assertSessionHasErrors();
        $this->assertArrayNotHasKey('card_token_id', session()->getOldInput());
        // The current catalogue edits local offers; recurring synchronization is not a visible action.
        $this->get('/admin/plans')->assertOk()->assertSee('Guardar soluciones del plan')
            ->assertDontSee('Sincronizar con Mercado Pago');
    }

    public function test_sandbox_tokenization_screen_exposes_only_public_key_and_never_auto_submits(): void
    {
        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('admin.mercadopago.show', $this->organization));

        $response->assertOk()->assertSee('Mercado Pago Sandbox')->assertSee('TEST-public-key-for-browser')
            ->assertSee('https://sdk.mercadopago.com/js/v2')->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertDontSee('TEST-fake-not-a-credential')
            ->assertDontSee('test-signature-secret')->assertSee($this->plan->name)
            ->assertSee('$'.number_format((float) $this->version->amount, 2).' '.$this->version->currency)
            ->assertSee('Mensual')->assertSee($this->version->trial_days.' días')
            ->assertSee('BillingPlanVersion')->assertSee('Sandbox');
        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, 'id="form-checkout"'));
        foreach (['cardNumber', 'expirationDate', 'securityCode'] as $field) {
            $this->assertStringContainsString('<div id="form-checkout__'.$field.'"', $html);
        }
        foreach (['cardholderName', 'issuer', 'installments', 'cardholderEmail'] as $field) {
            $this->assertStringContainsString('id="form-checkout__'.$field.'"', $html);
        }
        $this->assertStringNotContainsString('id="form-checkout__identificationType"', $html);
        $this->assertStringNotContainsString('id="form-checkout__identificationNumber"', $html);
        $this->assertStringContainsString('data-requires-identification="false"', $html);
        $script = file_get_contents(public_path('assets/admin/mercadopago-tokenization.js'));
        $this->assertStringNotContainsString('fetch(', $script);
        $this->assertStringNotContainsString('/preapproval', $script);
        $this->assertSame(1, substr_count($script, 'mercadoPago.cardForm({'));
        $this->assertStringContainsString("form.dataset.mpInitialized === 'true'", $script);
        $this->assertStringContainsString("id: 'form-checkout'", $script);
        foreach (['cardNumber', 'expirationDate', 'securityCode', 'cardholderName', 'issuer', 'installments', 'cardholderEmail'] as $field) {
            $this->assertStringContainsString("id: 'form-checkout__{$field}'", $script);
        }
        foreach (['cardNumber', 'expirationDate', 'securityCode'] as $field) {
            $this->assertStringContainsString("{$field}: { id: 'form-checkout__{$field}',", $script);
        }
        $this->assertStringContainsString('style: secureFieldStyle', $script);
        $this->assertStringContainsString('onReady:', $script);
        $this->assertStringContainsString('onIdentificationTypesReceived: (error, data)', $script);
        $this->assertStringContainsString('const types = Array.isArray(data) ? data.filter(type => type?.id && type?.name) : [];', $script);
        $this->assertStringContainsString('identificationType.replaceChildren(...types.map(type => {', $script);
        $this->assertStringContainsString('identificationTypesReady = false', $script);
        $this->assertStringContainsString('let identificationTypesReady = !requiresIdentification', $script);
        $this->assertStringContainsString('if (requiresIdentification)', $script);
        $this->assertStringNotContainsString("option.value = 'CURP'", $script);
        $this->assertStringNotContainsString("option.value = 'RFC'", $script);
        $this->assertStringContainsString('progress.hidden = false', $script);
        $this->assertStringContainsString('progress.hidden = pendingFetches === 0', $script);
        $this->assertStringContainsString('id="mp-token-progress" class="progress-bar" aria-label="Mercado Pago está procesando" hidden', $html);
        $this->assertStringContainsString('id="mp-tokenize" type="submit" disabled', $html);
        $this->assertStringContainsString('id="mp-subscription-form"', $html);
        $this->assertStringContainsString('id="mp-create-preapproval" type="button" disabled', $html);
        $this->assertSame(1, substr_count($html, 'id="mp-create-preapproval"'));
        $this->assertStringContainsString('method="POST" action="'.route('admin.mercadopago.start', $this->organization).'"', $html);
        $this->assertStringContainsString('name="payer_email" id="mp-payer-email"', $html);
        $this->assertStringContainsString('name="card_token_id" id="mp-card-token"', $html);
        $this->assertStringContainsString('Crear preapproval sandbox', $html);
        $this->assertStringContainsString('subscriptionForm.requestSubmit()', $script);
        $this->assertStringContainsString('payerEmailOriginal = emailField.value.trim()', $script);
        $this->assertStringContainsString("form.dataset.providerEnvironment === 'sandbox'", $script);
        $this->assertStringContainsString("console.info('Mercado Pago sandbox payerEmailDebug'", $script);
        $this->assertStringContainsString('payerEmailInput.value = payerEmailSnapshot', $script);
        $this->assertStringNotContainsString('payerEmailInput.value = data.cardholderEmail', $script);
        $this->assertSame(1, substr_count($script, "preapprovalButton.addEventListener('click'"));
        $this->assertSame(1, substr_count($script, "reportPreapprovalStage('preapproval_listener_attached')"));
        $this->assertStringContainsString("reportPreapprovalStage('preapproval_submit_started')", $script);
    }

    public function test_non_mexican_site_keeps_identification_fields_and_sdk_mapping(): void
    {
        config(['mercadopago.site_id' => 'MCO']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('admin.mercadopago.show', $this->organization));

        $response->assertOk()
            ->assertSee('data-requires-identification="true"', false)
            ->assertSee('id="form-checkout__identificationType"', false)
            ->assertSee('id="form-checkout__identificationNumber"', false);
    }

    public function test_missing_site_id_fails_closed_with_identification_required(): void
    {
        config(['mercadopago.site_id' => null]);

        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('admin.mercadopago.show', $this->organization))
            ->assertOk()
            ->assertSee('data-requires-identification="true"', false);
    }

    public function test_tokenization_screen_fails_closed_outside_configured_sandbox(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $path = route('admin.mercadopago.show', $this->organization);

        config(['mercadopago.sandbox_organization_ids' => []]);
        $this->actingAs($admin)->get($path)->assertForbidden();

        config(['app.env' => 'production', 'mercadopago.sandbox_organization_ids' => [$this->organization->id], 'mercadopago.environment' => 'production']);
        $this->get($path)->assertForbidden();

        config(['mercadopago.environment' => 'sandbox', 'mercadopago.enabled' => false]);
        $this->get($path)->assertForbidden();

        config(['mercadopago.enabled' => true, 'mercadopago.public_key' => null]);
        $this->get($path)->assertStatus(503);
    }

    public function test_tokenization_screen_lists_only_active_provider_scoped_versions(): void
    {
        $wrongPlan = Plan::create(['name' => 'Wrong account plan', 'slug' => 'wrong-account-plan', 'billing_interval' => 'monthly', 'price' => '99.00', 'currency' => 'MXN']);
        BillingPlanVersion::create(['plan_id' => $wrongPlan->id, 'provider' => 'mercadopago', 'provider_environment' => 'sandbox',
            'provider_account_id' => '9999', 'provider_plan_id' => 'wrong-plan', 'version' => 1, 'amount' => '99.00',
            'currency' => 'MXN', 'billing_interval' => 'monthly', 'trial_days' => 30, 'is_active' => true]);

        $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.mercadopago.show', $this->organization))
            ->assertOk()->assertSee($this->plan->name)->assertDontSee('Wrong account plan');
    }

    public function test_subscription_backend_prohibits_pan_and_cvv_without_flashing_them(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $response = $this->from(route('admin.mercadopago.show', $this->organization))
            ->post(route('admin.mercadopago.start', $this->organization), [
                'billing_plan_version_id' => $this->version->id,
                'payer_email' => 'buyer@example.test',
                'card_token_id' => 'ephemeral-test-token',
                'idempotency_key' => (string) Str::uuid(),
                'card_number' => '5555555555554444',
                'cvv' => '123',
            ]);

        $response->assertSessionHasErrors(['card_number', 'cvv']);
        $this->assertArrayNotHasKey('card_number', session()->getOldInput());
        $this->assertArrayNotHasKey('cvv', session()->getOldInput());
        $this->assertArrayNotHasKey('card_token_id', session()->getOldInput());
        Http::assertNothingSent();
    }

    public function test_production_mutations_are_blocked_before_http(): void
    {
        config(['mercadopago.environment' => 'production']);
        try {
            app(BillingGateway::class)->createPlan([], 'unused-key');
            $this->fail('Production must remain disabled.');
        } catch (BillingFailure $error) {
            $this->assertSame('production_mutations_disabled', $error->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_super_admin_start_cannot_target_an_organization_outside_sandbox_allowlist(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        config(['mercadopago.sandbox_organization_ids' => []]);
        $this->post(route('admin.mercadopago.start', $this->organization), ['billing_plan_version_id' => $this->version->id,
            'payer_email' => 'buyer@example.test', 'card_token_id' => 'ephemeral-test-token', 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors('mercadopago');
        Http::assertNothingSent();
    }

    public function test_sandbox_account_without_test_user_tag_is_allowed_when_strict_guards_pass(): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['id' => 1001, 'tags' => ['normal']])]);
        app(ProviderScope::class)->verifyAccount(app(BillingGateway::class));

        Http::assertSentCount(1);
    }

    public function test_sandbox_account_with_test_user_tag_remains_allowed(): void
    {
        app(ProviderScope::class)->verifyAccount(app(BillingGateway::class));

        Http::assertSentCount(1);
    }

    public function test_account_mismatch_is_rejected_regardless_of_tags(): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['id' => 9999, 'tags' => ['test_user', 'anything']])]);
        try {
            app(ProviderScope::class)->verifyAccount(app(BillingGateway::class));
            $this->fail('A mismatched seller must be rejected.');
        } catch (BillingFailure $error) {
            $this->assertSame('test_seller_required', $error->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_live_account_signal_is_rejected_when_provider_returns_it(): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['id' => 1001, 'tags' => ['test_user'], 'live_mode' => true])]);

        $this->expectExceptionMessage('test_seller_required');
        app(ProviderScope::class)->verifyAccount(app(BillingGateway::class));
    }

    public function test_sandbox_scope_accepts_explicit_non_live_resource(): void
    {
        $scope = app(ProviderScope::class);

        $scope->account(['collector_id' => 1001, 'live_mode' => false]);

        $this->assertFalse($scope->expectedLiveMode());
    }

    public function test_production_credential_declaration_is_rejected_in_sandbox_before_http(): void
    {
        config(['mercadopago.credential_type' => 'production', 'mercadopago.access_token' => 'APP_USR-production-shaped-token']);
        try {
            app(ProviderScope::class)->verifyAccount(app(BillingGateway::class));
            $this->fail('Production credentials must be rejected in sandbox.');
        } catch (BillingFailure $error) {
            $this->assertSame('test_credentials_required', $error->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_app_usr_without_explicit_test_provenance_is_rejected_before_http(): void
    {
        config(['mercadopago.credential_type' => null, 'mercadopago.access_token' => 'APP_USR-ambiguous-token']);
        try {
            app(ProviderScope::class)->verifyAccount(app(BillingGateway::class));
            $this->fail('Ambiguous APP_USR credentials must fail closed.');
        } catch (BillingFailure $error) {
            $this->assertSame('test_credentials_required', $error->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_app_usr_test_credential_shape_is_supported(): void
    {
        config(['mercadopago.access_token' => 'APP_USR-test-credential-shape']);
        app(ProviderScope::class)->verifyAccount(app(BillingGateway::class));

        Http::assertSentCount(1);
    }

    public function test_production_scope_accepts_declared_credentials_allowlist_and_live_account(): void
    {
        $this->productionScope();
        Http::swap(new Factory);
        Http::fake(['https://api.mercadopago.com/users/me' => Http::response(['id' => 2002, 'live_mode' => true])]);

        $scope = app(ProviderScope::class);
        $scope->organization($this->organization->id);
        $scope->verifyAccount(app(BillingGateway::class));
        $scope->account(['collector_id' => 2002, 'live_mode' => true]);

        $this->assertTrue($scope->expectedLiveMode());
        Http::assertSentCount(1);
    }

    public function test_production_scope_rejects_test_credentials_before_http(): void
    {
        $this->productionScope(['mercadopago.credential_type' => 'test']);

        $this->assertBillingFailure('production_credentials_required', fn () => app(ProviderScope::class)->ready());
        Http::assertNothingSent();
    }

    public function test_production_scope_ignores_deprecated_allowlists_and_blocks_only_new_checkout(): void
    {
        $this->productionScope(['mercadopago.production_organization_ids' => []]);
        config([
            'mercadopago.sandbox_organization_ids' => [$this->organization->id],
            'mercadopago.production_organization_ids' => [],
        ]);
        $scope = app(ProviderScope::class);
        $scope->organization($this->organization->id);
        $scope->checkoutOrganization($this->organization->id);

        $this->organization->forceFill(['mercadopago_checkout_blocked' => true])->save();
        $scope->organization($this->organization->id);
        $this->assertBillingFailure('organization_checkout_blocked', fn () => $scope->checkoutOrganization($this->organization->id));
        Http::assertNothingSent();
    }

    public function test_production_scope_rejects_non_live_or_mismatched_remote_account(): void
    {
        $this->productionScope();
        $scope = app(ProviderScope::class);
        $this->assertBillingFailure('production_resource_required', fn () => $scope->account(['collector_id' => 2002, 'live_mode' => false]));

        Http::swap(new Factory);
        Http::fake(['https://api.mercadopago.com/users/me' => Http::sequence()
            ->push(['id' => 9999, 'live_mode' => true])
            ->push(['id' => 2002, 'live_mode' => false])]);
        $this->assertBillingFailure('production_seller_required', fn () => $scope->verifyAccount(app(BillingGateway::class)));
        $this->assertBillingFailure('production_seller_required', fn () => $scope->verifyAccount(app(BillingGateway::class)));
        Http::assertSentCount(2);
    }

    public function test_absent_or_null_live_mode_is_not_inferred_as_the_opposite_environment(): void
    {
        $this->productionScope();
        $scope = app(ProviderScope::class);

        $scope->account(['collector_id' => 2002]);
        $scope->account(['collector_id' => 2002, 'live_mode' => null]);

        $this->addToAssertionCount(1);
    }

    public function test_unknown_environment_and_secret_bearing_misconfiguration_fail_closed_safely(): void
    {
        config(['mercadopago.environment' => 'staging', 'mercadopago.access_token' => 'APP_USR-super-secret-value']);
        try {
            app(ProviderScope::class)->ready();
            $this->fail('An unknown provider environment must fail closed.');
        } catch (BillingFailure $error) {
            $this->assertSame('invalid_provider_environment', $error->getMessage());
            $this->assertStringNotContainsString('APP_USR-', $error->getMessage());
            $this->assertStringNotContainsString('super-secret-value', $error->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_tenant_operations_require_nonempty_allowlist_and_existing_active_local_organization(): void
    {
        $scope = app(ProviderScope::class);

        config(['mercadopago.sandbox_organization_ids' => []]);
        $this->assertBillingFailure('organization_not_sandbox', fn () => $scope->organization($this->organization->id));

        $other = Organization::create(['name' => 'Not allowlisted', 'slug' => 'not-allowlisted']);
        config(['mercadopago.sandbox_organization_ids' => [$this->organization->id]]);
        $this->assertBillingFailure('organization_not_sandbox', fn () => $scope->organization($other->id));

        $missingLocalId = 358936103;
        config(['mercadopago.sandbox_organization_ids' => [$missingLocalId]]);
        $this->assertBillingFailure('organization_not_sandbox', fn () => $scope->organization($missingLocalId));

        $this->organization->update(['is_active' => false]);
        config(['mercadopago.sandbox_organization_ids' => [$this->organization->id]]);
        $this->assertBillingFailure('organization_not_sandbox', fn () => $scope->organization($this->organization->id));
    }

    private function assertBillingFailure(string $message, callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected billing guard to fail.');
        } catch (BillingFailure $error) {
            $this->assertSame($message, $error->getMessage());
        }
    }

    private function productionScope(array $overrides = []): void
    {
        config(array_merge([
            'mercadopago.enabled' => true,
            'mercadopago.environment' => 'production',
            'mercadopago.credential_type' => 'production',
            'mercadopago.access_token' => 'APP_USR-production-fake-not-a-credential',
            'mercadopago.account_id' => '2002',
            'mercadopago.production_organization_ids' => [$this->organization->id],
        ], $overrides));
    }

    public function test_uncertain_post_is_not_repeated_and_resource_can_be_recovered_by_verified_id(): void
    {
        $this->operation->delete();
        Http::swap(new Factory);
        Http::fake(['https://api.mercadopago.com/users/me' => Http::response(['id' => 1001, 'tags' => ['test_user']]),
            'https://api.mercadopago.com/preapproval' => Http::failedConnection()]);
        $key = (string) Str::uuid();
        try {
            app(BillingOperations::class)->start($this->organization, $this->version, 'buyer@example.test', 'ephemeral-test-token', $key);
            $this->fail('Expected uncertain operation.');
        } catch (BillingFailure $error) {
            $this->assertSame('provider_transport_failure', $error->getMessage());
        }
        $operation = BillingOperation::firstOrFail();
        $this->assertSame('uncertain', $operation->status);
        $this->assertSame('uncertain', app(BillingOperations::class)->start($this->organization, $this->version, 'buyer@example.test', 'ephemeral-test-token', $key)->status);
        Http::assertSentCount(3); // Two account checks and exactly one failed POST.
        Http::swap(new Factory);
        $this->remoteSubscription['external_reference'] = $operation->id;
        $this->fakeBillingHttp();
        $this->artisan('billing:recover-operation', ['operation' => $operation->id, 'resource' => 'sub123'])->assertSuccessful();
        $this->assertSame('completed', $operation->fresh()->status);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_a_new_approved_cycle_extends_coverage_once_and_older_cycles_cannot_shorten_it(): void
    {
        $this->processBillingEvent();
        $this->invoice['id'] = 'invoice456';
        $this->invoice['debit_date'] = '2026-11-01T00:00:00Z';
        $this->invoice['payment']['id'] = 45678;
        $this->remotePayment['id'] = 45678;
        $event = $this->processBillingEvent();
        $this->assertSame('processed', $event->status, $event->last_error ?? '');
        $this->assertSame('2026-12-01', Subscription::firstOrFail()->paid_through->toDateString());
        $this->processBillingEvent();
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('charges', 2);
    }

    public function test_automatic_reactivation_preserves_provider_cycle_and_records_one_explicit_transition(): void
    {
        $this->processBillingEvent();
        $this->travelTo(now()->setDate(2026, 11, 20));
        $this->invoice['id'] = 'invoice456';
        $this->invoice['debit_date'] = '2026-11-01T00:00:00Z';
        $this->invoice['payment']['id'] = 45678;
        $this->remotePayment['id'] = 45678;
        $this->remotePayment['date_approved'] = '2026-11-20T12:00:00Z';
        $this->remotePayment['date_last_updated'] = '2026-11-20T12:00:00Z';

        $event = $this->processBillingEvent();

        $this->assertSame('processed', $event->status, $event->last_error ?? '');
        $this->assertSame('2026-11-01', Charge::latest('id')->firstOrFail()->period_start->toDateString());
        $this->assertSame('2026-12-01', Subscription::firstOrFail()->paid_through->toDateString());
        $this->assertDatabaseHas('subscription_state_changes', ['from_status' => 'expired', 'to_status' => 'active']);
        $this->processBillingEvent($event);
        $this->assertDatabaseCount('subscription_state_changes', 1);
    }

    public function test_approved_cycle_extends_suspended_contract_without_lifting_suspension(): void
    {
        $this->processBillingEvent();
        Subscription::firstOrFail()->update(['status' => 'suspended']);
        $this->invoice['id'] = 'invoice456';
        $this->invoice['debit_date'] = '2026-11-01T00:00:00Z';
        $this->invoice['payment']['id'] = 45678;
        $this->remotePayment['id'] = 45678;

        $event = $this->processBillingEvent();

        $this->assertSame('processed', $event->status, $event->last_error ?? '');
        $this->assertSame('suspended', Subscription::firstOrFail()->status);
        $this->assertSame('2026-12-01', Subscription::firstOrFail()->paid_through->toDateString());
        $this->assertDatabaseMissing('subscription_state_changes', ['to_status' => 'active']);
    }

    public function test_yearly_period_is_preserved(): void
    {
        $this->version->update(['billing_interval' => 'yearly']);
        $this->remoteSubscription['auto_recurring']['frequency'] = 12;
        $this->assertSame('processed', $this->processBillingEvent()->status);
        $this->assertSame('2027-10-01', Subscription::firstOrFail()->paid_through->toDateString());
    }

    public function test_january_31_then_february_invoice_does_not_shift_next_month_to_march_28(): void
    {
        $this->invoice['debit_date'] = '2026-01-31T00:00:00Z';
        $this->assertSame('processed', $this->processBillingEvent()->status);
        $this->assertSame('2026-02-28', Subscription::firstOrFail()->paid_through->toDateString());
        $this->invoice['id'] = 'invoice456';
        $this->invoice['debit_date'] = '2026-02-28T08:00:00Z';
        $this->invoice['payment']['id'] = 45678;
        $this->remotePayment['id'] = 45678;
        $this->assertSame('processed', $this->processBillingEvent()->status);
        $this->assertSame('2026-03-31', Subscription::firstOrFail()->paid_through->toDateString());
    }

    public function test_different_invoice_with_overlapping_period_cannot_double_renew(): void
    {
        $this->processBillingEvent();
        $this->invoice['id'] = 'invoice456';
        $this->invoice['debit_date'] = '2026-10-02T00:00:00Z';
        $this->invoice['payment']['id'] = 45678;
        $this->remotePayment['id'] = 45678;
        $event = $this->processBillingEvent();
        $this->assertSame('overlapping_cycle_requires_review', $event->last_error);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_current_automatic_contract_cannot_be_replaced_through_manual_billing(): void
    {
        $this->processBillingEvent();
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->post(route('admin.subscriptions.store', $this->organization), ['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => '2026-10-05'])
            ->assertRedirect()->assertSessionHasErrors('plan_id');
        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_sync_from_internal_ui_reuses_inbox_and_finishes_operation(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->post(route('admin.mercadopago.sync', $this->operation))->assertRedirect()->assertSessionHasNoErrors();
        Http::assertNothingSent();
        $sync = BillingOperation::where('kind', 'sync_subscription')->firstOrFail();
        $event = $this->processBillingEvent(BillingEvent::firstOrFail());
        $this->assertSame('processed', $event->status, $event->last_error ?? '');
        $this->assertSame('completed', $sync->fresh()->status);
    }

    public function test_uncertain_cancellation_is_recovered_by_reading_remote_state_before_any_repeat_put(): void
    {
        $this->processBillingEvent();
        $subscription = Subscription::firstOrFail();
        $service = app(BillingOperations::class);
        $operation = $service->cancel($subscription);
        $operation->update(['status' => 'uncertain', 'last_error' => 'provider_transport_failure']);
        $this->remoteSubscription['status'] = 'cancelled';
        $this->assertSame('completed', $service->cancel($subscription)->status);
        $this->assertCount(1, Http::recorded(fn ($request) => $request->method() === 'PUT'));
        $this->assertNull($operation->fresh()->last_error);
        $this->assertSame('2026-11-01', $subscription->fresh()->paid_through->toDateString());
    }

    public function test_event_lease_recovers_after_a_crashed_worker(): void
    {
        $event = $this->billingEvent();
        $event->update(['status' => 'processing', 'attempts' => 1, 'available_at' => now()->addMinutes(2)]);
        $this->processBillingEvent($event);
        Http::assertNothingSent();
        $this->travelTo(now()->addMinutes(3));
        $this->assertSame('processed', $this->processBillingEvent($event)->status);
        $this->assertSame(2, $event->fresh()->attempts);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_existing_event_organization_and_local_amount_cannot_be_changed_silently(): void
    {
        $other = Organization::create(['name' => 'Wrong tenant', 'slug' => 'wrong-tenant']);
        $event = $this->billingEvent();
        $event->update(['organization_id' => $other->id]);
        $this->assertSame('event_organization_mismatch', $this->processBillingEvent($event)->last_error);
        $this->assertDatabaseCount('payments', 0);
        $this->processBillingEvent();
        Subscription::firstOrFail()->update(['amount' => '1.00']);
        $this->assertSame('local_tenant_correlation_mismatch', $this->processBillingEvent()->last_error);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_refund_is_held_for_review_instead_of_creating_or_destroying_money(): void
    {
        $this->processBillingEvent();
        $this->remotePayment['status'] = 'refunded';
        $this->assertSame('financial_reversal_requires_review', $this->processBillingEvent()->last_error);
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('499.00', Payment::firstOrFail()->amount);
    }

    private function signedWebhook(string $id = '12345', string $topic = 'payment', ?string $signature = null, ?string $bodyId = null, ?string $query = null, ?string $requestId = 'request123', array $bodyOverrides = [])
    {
        $manifest = 'id:'.$id.';'.($requestId !== null ? 'request-id:'.$requestId.';' : '').'ts:100;';
        $hash = hash_hmac('sha256', $manifest, config('mercadopago.webhook_secret'));
        $headers = ['x-signature' => $signature ?? 'ts=100,v1='.$hash];
        if ($requestId !== null) {
            $headers['x-request-id'] = $requestId;
        }

        $body = array_replace_recursive(['id' => 'event123', 'type' => $topic,
            'data' => ['id' => $bodyId ?? $id], 'sensitive' => 'secret-payload'], $bodyOverrides);

        return $this->withHeaders($headers)
            ->postJson('/webhooks/mercadopago?'.($query ?? 'data.id='.$id), $body);
    }
}
