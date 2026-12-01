<?php

namespace Tests\Feature;

use App\Billing\BillingFailure;
use App\Billing\BillingGateway;
use App\Billing\ProviderHttpFailure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CheckoutGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = '5f041a26-f1e4-40e1-81ef-f4777c991db5';

    private const REFERENCE = 'ee8cd032-33f3-4478-ae90-1c4f324ec7d4';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mercadopago.enabled' => true,
            'mercadopago.environment' => 'sandbox',
            'mercadopago.access_token' => 'TEST-checkout-secret-not-real',
            'mercadopago.statement_descriptor' => 'ACERCA',
            'mercadopago.item_category_id' => 'services',
        ]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
    }

    public function test_create_checkout_order_translates_provider_agnostic_data_and_normalizes_response(): void
    {
        Http::fake(['https://api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD_TEST_001',
            'status' => 'created',
            'external_reference' => self::REFERENCE,
            'checkout_url' => 'https://sandbox.mercadopago.test/checkout/ORD_TEST_001',
            'total_amount' => '129.00',
            'currency' => 'MXN',
        ], 201)]);

        $result = app(BillingGateway::class)->createCheckoutOrder($this->data(), self::KEY);

        $this->assertSame([
            'id' => 'ORD_TEST_001',
            'status' => 'created',
            'status_detail' => null,
            'checkout_url' => 'https://sandbox.mercadopago.test/checkout/ORD_TEST_001',
            'external_reference' => self::REFERENCE,
            'amount' => '129.00',
            'currency' => 'MXN',
            'payer' => null,
            'provider_account_id' => null,
            'live_mode' => null,
            'created_date' => null,
            'last_updated_date' => null,
            'transactions' => [],
        ], $result);

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && $request->url() === 'https://api.mercadopago.com/v1/orders'
                && $request->hasHeader('Authorization', 'Bearer TEST-checkout-secret-not-real')
                && $request->hasHeader('X-Idempotency-Key', self::KEY)
                && array_keys($request->data()) === [
                    'type', 'total_amount', 'external_reference', 'processing_mode', 'payer', 'items', 'config',
                ]
                && $request['type'] === 'online'
                && $request['processing_mode'] === 'manual'
                && $request['total_amount'] === '129.00'
                && $request['external_reference'] === self::REFERENCE
                && $request['payer'] === ['email' => 'buyer@testuser.com']
                && $request['items'] === [[
                    'title' => 'Menú Esencial',
                    'description' => 'Menú Esencial',
                    'quantity' => 1,
                    'unit_price' => '129.00',
                ]]
                && $request['config'] === [
                    'statement_descriptor' => 'ACERCA',
                    'online' => [
                        'success_url' => 'https://example.test/billing/return',
                        'failure_url' => 'https://example.test/billing/return',
                        'pending_url' => 'https://example.test/billing/return',
                    ],
                ]
                && ! isset($request['additional_info']);
        });
        Http::assertSentCount(1);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('charges', 0);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_checkout_payload_is_historical_baseline_plus_only_payer_and_statement_descriptor(): void
    {
        Http::fake(['https://api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD_BASELINE_PLUS_QUALITY',
            'status' => 'created',
            'external_reference' => self::REFERENCE,
            'checkout_url' => 'https://sandbox.mercadopago.test/checkout/ORD_BASELINE_PLUS_QUALITY',
            'total_amount' => '129.00',
            'currency' => 'MXN',
        ], 201)]);

        app(BillingGateway::class)->createCheckoutOrder($this->data(), self::KEY);

        $recorded = Http::recorded(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://api.mercadopago.com/v1/orders');
        $this->assertCount(1, $recorded);
        [$request] = $recorded->first();
        $baseline = [
            'type' => 'online',
            'total_amount' => '129.00',
            'external_reference' => self::REFERENCE,
            'processing_mode' => 'manual',
            'items' => [[
                'title' => 'Menú Esencial',
                'description' => 'Menú Esencial',
                'quantity' => 1,
                'unit_price' => '129.00',
            ]],
            'config' => ['online' => [
                'success_url' => 'https://example.test/billing/return',
                'failure_url' => 'https://example.test/billing/return',
                'pending_url' => 'https://example.test/billing/return',
            ]],
        ];
        $current = $request->data();

        $this->assertSame(['payer'], array_values(array_diff(array_keys($current), array_keys($baseline))));
        $this->assertSame(['statement_descriptor'], array_values(array_diff(
            array_keys($current['config']),
            array_keys($baseline['config']),
        )));
        $this->assertSame(['email' => 'buyer@testuser.com'], $current['payer']);
        $this->assertSame('ACERCA', $current['config']['statement_descriptor']);
        $this->assertSame(self::KEY, $request->header('X-Idempotency-Key')[0]);
        $this->assertIsString($current['total_amount']);
        $this->assertIsString($current['items'][0]['unit_price']);
        $this->assertIsInt($current['items'][0]['quantity']);

        unset($current['payer'], $current['config']['statement_descriptor']);
        $this->assertSame($baseline, $current);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('charges', 0);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_cents_are_converted_without_floating_point_or_loss(): void
    {
        foreach ([1 => '0.01', 12901 => '129.01', 12999 => '129.99'] as $cents => $expected) {
            Http::fake(['https://api.mercadopago.com/v1/orders' => Http::response([
                'id' => 'ORD_'.$cents,
                'status' => 'created',
                'external_reference' => self::REFERENCE,
                'checkout_url' => 'https://sandbox.mercadopago.test/checkout/ORD_'.$cents,
                'total_amount' => $expected,
                'currency' => 'MXN',
            ], 201)]);

            app(BillingGateway::class)->createCheckoutOrder($this->data($cents), self::KEY.'-'.$cents);
            Http::assertSent(fn ($request) => $request['total_amount'] === $expected
                && $request['items'][0]['unit_price'] === $expected);
        }
    }

    public function test_get_checkout_order_uses_fixed_route_and_preserves_safe_reconciliation_data(): void
    {
        Http::fake(['https://api.mercadopago.com/v1/orders/ORD_TEST_001' => Http::response([
            'id' => 'ORD_TEST_001',
            'status' => 'processed',
            'status_detail' => 'accredited',
            'external_reference' => self::REFERENCE,
            'total_amount' => '129.00',
            'currency' => 'MXN',
            'user_id' => 1001,
            'created_date' => '2026-10-04T22:41:55.266Z',
            'last_updated_date' => '2026-10-04T22:49:48.557Z',
            'payer' => ['id' => 2002, 'email' => 'buyer@testuser.com', 'private' => 'discarded'],
            'client_token' => 'must-not-be-returned',
            'transactions' => ['payments' => [[
                'id' => 'PAY_TEST_001',
                'status' => 'processed',
                'amount' => '129.00',
                'date_approved' => '2026-10-04T22:49:47.000Z',
                'payment_method' => ['id' => 'visa', 'type' => 'credit_card', 'installments' => 1, 'token' => 'discard-me'],
            ]]],
        ])]);

        $result = app(BillingGateway::class)->getCheckoutOrder('ORD_TEST_001');

        $this->assertSame('ORD_TEST_001', $result['id']);
        $this->assertSame('processed', $result['status']);
        $this->assertSame(self::REFERENCE, $result['external_reference']);
        $this->assertSame('129.00', $result['amount']);
        $this->assertSame('MXN', $result['currency']);
        $this->assertSame('1001', $result['provider_account_id']);
        $this->assertSame('2026-10-04T22:41:55.266Z', $result['created_date']);
        $this->assertSame('2026-10-04T22:49:48.557Z', $result['last_updated_date']);
        $this->assertSame(['id' => '2002', 'email' => 'buyer@testuser.com'], $result['payer']);
        $this->assertSame('PAY_TEST_001', $result['transactions']['payments'][0]['id']);
        $this->assertSame('2026-10-04T22:49:47.000Z', $result['transactions']['payments'][0]['date_approved']);
        $this->assertSame(['id' => 'visa', 'type' => 'credit_card', 'installments' => 1], $result['transactions']['payments'][0]['payment_method']);
        $this->assertStringNotContainsString('must-not-be-returned', json_encode($result));
        $this->assertStringNotContainsString('discard-me', json_encode($result));
        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && $request->url() === 'https://api.mercadopago.com/v1/orders/ORD_TEST_001');
        Http::assertSentCount(1);
    }

    #[DataProvider('providerErrors')]
    public function test_checkout_errors_are_sanitized(int $status): void
    {
        Http::fake(['https://api.mercadopago.com/v1/orders' => Http::response([
            'error' => 'checkout_error',
            'message' => 'Authorization: Bearer TEST-secret buyer@example.test',
            'access_token' => 'TEST-never-visible',
            'cause' => [['code' => 'invalid_order', 'description' => 'card_token_id=0123456789abcdef0123456789abcdef']],
        ], $status)]);

        try {
            app(BillingGateway::class)->createCheckoutOrder($this->data(), self::KEY);
            $this->fail('The provider error must throw.');
        } catch (ProviderHttpFailure $error) {
            $this->assertSame($status, $error->httpStatus);
            $this->assertSame('/v1/orders', $error->endpoint);
            $this->assertStringContainsString('checkout_error', $error->getMessage());
            $this->assertStringContainsString('[redacted]', $error->getMessage());
            foreach (['TEST-secret', 'TEST-never-visible', 'buyer@example.test', '0123456789abcdef0123456789abcdef'] as $secret) {
                $this->assertStringNotContainsString($secret, $error->getMessage());
                $this->assertStringNotContainsString($secret, json_encode($error->logContext()));
            }
        }
        Http::assertSentCount(1);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('charges', 0);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public static function providerErrors(): array
    {
        return [
            'bad request' => [400],
            'unauthorized' => [401],
            'not found' => [404],
            'conflict' => [409],
            'server error' => [500],
        ];
    }

    public function test_nested_provider_errors_are_bounded_allowlisted_and_sanitized(): void
    {
        $details = [[
            'code' => 'invalid_email_for_sandbox',
            'field' => 'payer.email',
            'message' => 'Invalid buyer buyer@example.test; access_token=plain-secret-value; retry at https://checkout.example.test/private',
            'checkout_url' => 'https://checkout.example.test/private',
            'raw_body' => 'must-not-survive',
        ]];
        foreach (range(2, 6) as $index) {
            $details[] = ['code' => 'detail_'.$index, 'message' => str_repeat('x', 200)];
        }
        Http::fake(['https://api.mercadopago.com/v1/orders' => Http::response([
            'details' => $details,
            'errors' => [
                'error' => 'validation_error',
                'description' => 'Authorization: Bearer APP_USR-private-token',
                'access_token' => 'TEST-private-token',
            ],
            'ignored_raw_body' => ['card_token_id' => '0123456789abcdef0123456789abcdef'],
        ], 400)]);

        try {
            app(BillingGateway::class)->createCheckoutOrder($this->data(), self::KEY);
            $this->fail('The provider error must throw.');
        } catch (ProviderHttpFailure $error) {
            $this->assertCount(5, $error->diagnostic['details']);
            $this->assertSame('invalid_email_for_sandbox', $error->diagnostic['details'][0]['code']);
            $this->assertSame('payer.email', $error->diagnostic['details'][0]['field']);
            $this->assertSame('validation_error', $error->diagnostic['errors'][0]['error']);
            $this->assertLessThanOrEqual(160, mb_strlen($error->diagnostic['details'][1]['message']));
            $this->assertStringContainsString('details=code=invalid_email_for_sandbox', $error->getMessage());
            $this->assertStringContainsString('errors=error=validation_error', $error->getMessage());
            $this->assertLessThanOrEqual(500, strlen($error->getMessage()));

            $serialized = json_encode([$error->diagnostic, $error->logContext(), $error->getMessage()]);
            foreach (['buyer@example.test', 'https://checkout.example.test/private', 'APP_USR-private-token',
                'TEST-private-token', 'plain-secret-value', '0123456789abcdef0123456789abcdef', 'raw_body', 'ignored_raw_body'] as $secret) {
                $this->assertStringNotContainsString($secret, $serialized);
            }
        }

        Http::assertSentCount(1);
    }

    public function test_invalid_checkout_input_is_rejected_before_http(): void
    {
        Http::fake();

        foreach ([
            ['amount_cents' => 129.00],
            ['currency' => 'mxn'],
            ['currency' => 'USD'],
            ['external_reference' => str_repeat('x', 65)],
            ['concept' => "unsafe\nconcept"],
            ['return_url' => 'http://example.test/return'],
        ] as $change) {
            try {
                app(BillingGateway::class)->createCheckoutOrder(array_replace($this->data(), $change), self::KEY);
                $this->fail('Invalid checkout input must be rejected.');
            } catch (BillingFailure) {
                // Expected.
            }
        }

        Http::assertNothingSent();
    }

    public function test_invalid_statement_descriptor_fails_closed_before_http(): void
    {
        Http::fake();
        config(['mercadopago.statement_descriptor' => 'DESCRIPTOR DEMASIADO LARGO']);

        try {
            app(BillingGateway::class)->createCheckoutOrder($this->data(), self::KEY);
            $this->fail('An invalid statement descriptor must fail closed.');
        } catch (BillingFailure $error) {
            $this->assertSame('invalid_statement_descriptor', $error->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_checkout_quality_fields_are_stable_while_payer_follows_environment_rules(): void
    {
        foreach (['sandbox', 'production'] as $environment) {
            $payerEmail = $environment === 'production' ? 'buyer@example.com' : 'buyer@testuser.com';
            config([
                'mercadopago.environment' => $environment,
                'mercadopago.credential_type' => $environment === 'production' ? 'production' : 'test',
                'mercadopago.account_id' => '2002',
                'mercadopago.checkout_enabled' => true,
                'mercadopago.access_token' => $environment === 'production' ? 'APP_USR-fake-production-token' : 'TEST-checkout-secret-not-real',
            ]);
            Http::fake(['https://api.mercadopago.com/v1/orders' => Http::response([
                'id' => 'ORD_'.strtoupper($environment), 'status' => 'created',
                'external_reference' => self::REFERENCE,
                'checkout_url' => 'https://example.test/checkout/'.$environment,
                'total_amount' => '129.00', 'currency' => 'MXN',
                'user_id' => 2002, 'live_mode' => $environment === 'production',
            ], 201)]);

            app(BillingGateway::class)->createCheckoutOrder($this->data(email: $payerEmail), self::KEY.'-'.$environment);

            Http::assertSent(fn ($request) => $request['payer']['email'] === $payerEmail
                && $request['items'][0]['title'] === 'Menú Esencial'
                && $request['items'][0]['description'] === 'Menú Esencial'
                && $request['items'][0]['quantity'] === 1
                && $request['items'][0]['unit_price'] === '129.00'
                && ! isset($request['items'][0]['total_amount'])
                && ! isset($request['items'][0]['category_id'])
                && $request['config']['statement_descriptor'] === 'ACERCA'
                && ! isset($request['additional_info']));
        }
    }

    #[DataProvider('invalidSandboxPayerEmails')]
    public function test_sandbox_rejects_non_test_buyer_email_before_http(mixed $email): void
    {
        Http::fake();

        try {
            app(BillingGateway::class)->createCheckoutOrder($this->data(email: $email), self::KEY);
            $this->fail('Sandbox must reject an invalid test buyer email.');
        } catch (BillingFailure $error) {
            $this->assertSame('sandbox_payer_email_invalid', $error->getMessage());
        }

        Http::assertNothingSent();
    }

    public static function invalidSandboxPayerEmails(): array
    {
        return [
            'business email' => ['buyer@efra.biz'],
            'empty' => [''],
            'invalid syntax' => ['not-an-email'],
            'lookalike domain' => ['buyer@eviltestuser.com'],
        ];
    }

    public function test_production_rejects_testuser_payer_before_http(): void
    {
        Http::fake();
        config([
            'mercadopago.environment' => 'production',
            'mercadopago.credential_type' => 'production',
            'mercadopago.account_id' => '2002',
            'mercadopago.checkout_enabled' => true,
            'mercadopago.access_token' => 'APP_USR-fake-production-token',
        ]);

        try {
            app(BillingGateway::class)->createCheckoutOrder(array_replace($this->data(), [
                'payer_email' => 'buyer@testuser.com',
            ]), self::KEY);
            $this->fail('Production must reject a TESTUSER payer.');
        } catch (BillingFailure $error) {
            $this->assertSame('production_payer_required', $error->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_production_checkout_order_respects_kill_switch_before_http(): void
    {
        config([
            'mercadopago.environment' => 'production',
            'mercadopago.access_token' => 'APP_USR-fake-production-token',
        ]);

        try {
            app(BillingGateway::class)->createCheckoutOrder($this->data(email: 'buyer@example.com'), self::KEY);
            $this->fail('The Checkout kill switch must block production.');
        } catch (BillingFailure $error) {
            $this->assertSame('checkout_disabled', $error->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_production_checkout_order_capability_allows_only_orders(): void
    {
        config([
            'mercadopago.environment' => 'production',
            'mercadopago.credential_type' => 'production',
            'mercadopago.account_id' => '2002',
            'mercadopago.checkout_enabled' => true,
            'mercadopago.access_token' => 'APP_USR-fake-production-token',
        ]);
        Http::fake(['https://api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD_LIVE_001',
            'status' => 'created',
            'external_reference' => self::REFERENCE,
            'checkout_url' => 'https://www.mercadopago.com/checkout/ORD_LIVE_001',
            'total_amount' => '129.00',
            'currency' => 'MXN',
            'user_id' => 2002,
            'live_mode' => true,
        ], 201)]);

        $result = app(BillingGateway::class)->createCheckoutOrder($this->data(email: 'buyer@example.com'), self::KEY);

        $this->assertSame('ORD_LIVE_001', $result['id']);
        $this->assertTrue($result['live_mode']);
        $this->assertSame('2002', $result['provider_account_id']);
        Http::assertSentCount(1);
    }

    public function test_production_preapproval_mutations_remain_blocked_before_http(): void
    {
        config([
            'mercadopago.environment' => 'production',
            'mercadopago.credential_type' => 'production',
            'mercadopago.account_id' => '2002',
            'mercadopago.checkout_enabled' => true,
            'mercadopago.access_token' => 'APP_USR-fake-production-token',
        ]);

        foreach ([
            fn () => app(BillingGateway::class)->createPlan([], self::KEY),
            fn () => app(BillingGateway::class)->createSubscription([], self::KEY),
            fn () => app(BillingGateway::class)->updateSubscription('PREAPPROVAL1', [], self::KEY),
        ] as $mutation) {
            try {
                $mutation();
                $this->fail('Non-Checkout production mutations must remain disabled.');
            } catch (BillingFailure $error) {
                $this->assertSame('production_mutations_disabled', $error->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    private function data(int $cents = 12900, mixed $email = 'buyer@testuser.com'): array
    {
        return [
            'external_reference' => self::REFERENCE,
            'amount_cents' => $cents,
            'currency' => 'MXN',
            'concept' => 'Menú Esencial',
            'return_url' => 'https://example.test/billing/return',
            'payer_email' => $email,
            'payer_registration_date' => '2026-10-05T14:00:00.000Z',
        ];
    }
}
