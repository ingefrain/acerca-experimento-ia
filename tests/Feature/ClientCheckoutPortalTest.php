<?php

namespace Tests\Feature;

use App\Billing\ClientCheckoutEligibility;
use App\Models\BillingOperation;
use App\Models\Charge;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class ClientCheckoutPortalTest extends TestCase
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
            'mercadopago.access_token' => 'TEST-client-checkout',
            'mercadopago.back_url' => 'https://example.test/admin',
            'mercadopago.statement_descriptor' => 'ACERCA',
            'mercadopago.item_category_id' => 'services',
            'mercadopago.sandbox_payer_email' => 'checkout-buyer@testuser.com',
            'mercadopago.sandbox_organization_ids' => [$this->a->id],
        ]);
        Http::preventStrayRequests();
    }

    public function test_pending_manual_and_subscription_charges_show_only_client_checkout_action(): void
    {
        $manual = $this->charge('manual', 'Cargo extraordinario');
        $contract = $this->charge('subscription', 'Mensualidad contractual');

        $response = $this->get(route('admin.subscription'))->assertOk()
            ->assertSee('Pagar con Mercado Pago')
            ->assertSee('Serás redirigido a Mercado Pago para completar el pago')
            ->assertDontSee('Registrar pago');

        $html = $response->getContent();
        $this->assertSame(2, substr_count($html, 'Pagar con Mercado Pago'));
        $this->assertStringContainsString(route('admin.client-checkout.store', $manual), $html);
        $this->assertStringContainsString(route('admin.client-checkout.store', $contract), $html);
    }

    public function test_checkout_kill_switch_hides_cta_and_blocks_direct_post_before_operation_or_http(): void
    {
        config(['mercadopago.checkout_enabled' => false]);
        Http::fake();
        $charge = $this->charge('manual', 'Checkout apagado');

        $this->get(route('admin.subscription'))->assertOk()
            ->assertDontSee('Pagar con Mercado Pago')
            ->assertSee('Checkout apagado');
        $this->from(route('admin.subscription'))
            ->post(route('admin.client-checkout.store', $charge), ['_form' => 'client-checkout-'.$charge->id])
            ->assertRedirect(route('admin.subscription'))
            ->assertSessionHasErrors('checkout');

        $this->assertDatabaseCount('billing_operations', 0);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_paid_cancelled_and_uncertain_charges_do_not_show_checkout_action(): void
    {
        $paid = $this->charge('manual', 'Cargo pagado');
        $this->payment($paid, '100.00');
        $cancelled = $this->charge('manual', 'Cargo cancelado');
        $cancelled->update(['status' => 'cancelled']);
        $uncertain = $this->charge('manual', 'Cargo incierto');
        $this->operation($uncertain, 'uncertain');

        $html = $this->get(route('admin.subscription'))->assertOk()->getContent();

        foreach ([$paid, $cancelled, $uncertain] as $charge) {
            $this->assertStringNotContainsString(route('admin.client-checkout.store', $charge), $html);
        }
    }

    public function test_post_uses_charge_snapshot_redirects_and_double_click_reuses_one_order(): void
    {
        $this->fakeGateway();
        $charge = $this->charge('subscription', 'Mensualidad segura');

        $first = $this->post(route('admin.client-checkout.store', $charge), [
            'amount' => '0.01',
            'payer_email' => 'attacker@example.test',
        ]);
        $first->assertRedirect();
        $second = $this->post(route('admin.client-checkout.store', $charge), ['amount' => '999999.99']);
        $second->assertRedirect($first->headers->get('Location'));

        $operation = BillingOperation::where('charge_id', $charge->id)->sole();
        $this->assertSame(10000, $operation->request_data['amount_cents']);
        $this->assertSame('https://example.test/admin/account/billing/return', $operation->request_data['return_url']);
        $this->assertSame('checkout-buyer@testuser.com', $operation->request_data['payer_email']);
        $this->assertDatabaseCount('billing_operations', 1);
        $this->assertSame(1, $this->orderPostCount());
        $this->assertDatabaseCount('payments', 0);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request['total_amount'] === '100.00'
            && $request['payer']['email'] === 'checkout-buyer@testuser.com'
            && $request['payer']['email'] !== 'attacker@example.test'
            && ! isset($request['additional_info'])
            && ! isset($request['items'][0]['total_amount'])
            && ! isset($request['items'][0]['category_id'])
            && ! isset($request['payer']['first_name'], $request['payer']['last_name'])
            && $request['config']['online']['success_url'] === 'https://example.test/admin/account/billing/return');
    }

    public function test_production_client_checkout_uses_server_charge_and_configured_return_route(): void
    {
        $this->productionMode();
        $this->fakeGateway();
        $charge = $this->charge('manual', 'Production client fake');

        $response = $this->post(route('admin.client-checkout.store', $charge), [
            'amount' => '0.01',
            'currency' => 'USD',
            'organization_id' => $this->b->id,
            'payer_email' => 'ignored@example.test',
        ]);

        $operation = BillingOperation::where('charge_id', $charge->id)->sole();
        $response->assertRedirect('https://www.mercadopago.com/checkout/'.$operation->id);
        $this->assertSame('production', $operation->provider_environment);
        $this->assertSame('2002', $operation->provider_account_id);
        $this->assertSame(10000, $operation->request_data['amount_cents']);
        $this->assertSame('MXN', $operation->request_data['currency']);
        $this->assertSame($this->a->id, $operation->organization_id);
        $this->assertSame('https://acerca.mx/admin/account/billing/return', $operation->request_data['return_url']);
        $this->assertSame($this->client->email, $operation->request_data['payer_email']);
        $this->assertNotSame(config('mercadopago.sandbox_payer_email'), $operation->request_data['payer_email']);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request['total_amount'] === '100.00'
            && $request['external_reference'] === $operation->id
            && $request['payer']['email'] === $this->client->email
            && $request['payer']['email'] !== 'ignored@example.test'
            && $request['items'][0]['quantity'] === 1
            && $request['items'][0]['unit_price'] === '100.00'
            && ! isset($request['items'][0]['total_amount'])
            && ! isset($request['items'][0]['category_id'])
            && ! isset($request['additional_info'])
            && $request['config']['statement_descriptor'] === 'ACERCA'
            && $request['config']['online']['success_url'] === 'https://acerca.mx/admin/account/billing/return'
            && $request['config']['online']['failure_url'] === 'https://acerca.mx/admin/account/billing/return'
            && $request['config']['online']['pending_url'] === 'https://acerca.mx/admin/account/billing/return');
        $this->assertSame(1, $this->orderPostCount());
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_production_active_unblocked_organization_does_not_require_deprecated_allowlist(): void
    {
        $this->productionMode();
        config(['mercadopago.production_organization_ids' => []]);
        $this->fakeGateway();
        $charge = $this->charge('manual', 'Production without allowlist');

        $this->get(route('admin.subscription'))->assertOk()
            ->assertSee('Pagar con Mercado Pago')
            ->assertDontSee('El pago en línea no está disponible para esta cuenta');
        $this->post(route('admin.client-checkout.store', $charge))->assertRedirect();

        $this->assertDatabaseHas('billing_operations', [
            'charge_id' => $charge->id,
            'provider_environment' => 'production',
            'status' => 'completed',
        ]);
        $this->assertSame(1, $this->orderPostCount());
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_production_blocked_organization_has_no_cta_and_direct_post_fails_closed(): void
    {
        $this->productionMode();
        $this->a->forceFill(['mercadopago_checkout_blocked' => true])->save();
        Http::fake();
        Log::spy();
        $charge = $this->charge('manual', 'Cargo aún visible');

        $this->get(route('admin.subscription'))->assertOk()
            ->assertSee('Cargo aún visible')
            ->assertSee('Saldo pendiente')
            ->assertSee('Cobertura')
            ->assertSee('Historial de pagos')
            ->assertSee('El pago en línea no está disponible para esta cuenta. Contacta a ACERCA.')
            ->assertDontSee('Pagar con Mercado Pago');
        $this->from(route('admin.subscription'))
            ->post(route('admin.client-checkout.store', $charge), ['_form' => 'client-checkout-'.$charge->id])
            ->assertRedirect(route('admin.subscription'))
            ->assertSessionHasErrors([
                'checkout' => 'El pago en línea no está disponible para esta cuenta. Contacta a ACERCA.',
            ]);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $event, array $context) => $event === 'billing.client_checkout'
            && $context['charge_id'] === $charge->id
            && $context['organization_id'] === $this->a->id
            && $context['result'] === 'organization_checkout_blocked');
        $this->assertDatabaseCount('billing_operations', 0);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_sandbox_allowlist_behavior_is_unchanged_by_production_block_flag(): void
    {
        $this->a->forceFill(['mercadopago_checkout_blocked' => true])->save();
        $this->fakeGateway();
        $charge = $this->charge('manual', 'Sandbox controlado');

        $this->get(route('admin.subscription'))->assertOk()
            ->assertSee('Pagar con Mercado Pago')
            ->assertDontSee('El pago en línea no está disponible para esta cuenta');

        $this->assertTrue(app(ClientCheckoutEligibility::class)->allows($charge, $this->a->fresh()));
        $this->post(route('admin.client-checkout.store', $charge))->assertRedirect();
        $this->assertDatabaseHas('billing_operations', [
            'charge_id' => $charge->id,
            'provider_environment' => 'sandbox',
            'status' => 'completed',
        ]);
        $this->assertSame(1, $this->orderPostCount());
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cross_tenant_and_non_admin_client_cannot_start_checkout(): void
    {
        Http::fake();
        $foreign = $this->b->charges()->create([
            'kind' => 'manual', 'amount' => '100.00', 'currency' => 'MXN',
            'due_date' => '2026-10-05', 'status' => 'pending', 'concept' => 'Cargo ajeno',
        ]);
        $own = $this->charge('manual', 'Cargo propio');

        $this->post(route('admin.client-checkout.store', $foreign))->assertNotFound();
        $this->role('organization_viewer');
        $this->post(route('admin.client-checkout.store', $own))->assertForbidden();
        $this->get(route('admin.subscription'))->assertOk()->assertDontSee('Pagar con Mercado Pago');

        Http::assertNothingSent();
        $this->assertDatabaseCount('billing_operations', 0);
    }

    #[DataProvider('invalidSandboxPayerEmails')]
    public function test_sandbox_checkout_fails_before_operation_or_http_when_test_buyer_email_is_invalid(mixed $email): void
    {
        Http::fake();
        config(['mercadopago.sandbox_payer_email' => $email]);
        $charge = $this->charge('manual', 'Buyer sandbox inválido');

        $this->from(route('admin.subscription'))
            ->post(route('admin.client-checkout.store', $charge), [
                'payer_email' => 'browser-buyer@testuser.com',
            ])
            ->assertRedirect(route('admin.subscription'))
            ->assertSessionHasErrors([
                'checkout' => 'No fue posible iniciar el pago con Mercado Pago: sandbox_payer_email_invalid.',
            ]);

        Http::assertNothingSent();
        $this->assertDatabaseCount('billing_operations', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public static function invalidSandboxPayerEmails(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'business email' => ['buyer@efra.biz'],
            'invalid syntax' => ['not-an-email'],
            'lookalike domain' => ['buyer@eviltestuser.com'],
        ];
    }

    public function test_production_checkout_fails_closed_when_authenticated_user_has_no_valid_email(): void
    {
        Http::fake();
        $this->productionMode();
        $this->client->forceFill(['email' => 'not-an-email'])->save();
        $this->actingAs($this->client->fresh());
        $charge = $this->charge('manual', 'Comprador sin email válido');

        $this->from(route('admin.subscription'))
            ->post(route('admin.client-checkout.store', $charge), [
                'payer_email' => 'browser-value@example.test',
            ])
            ->assertRedirect(route('admin.subscription'))
            ->assertSessionHasErrors([
                'checkout' => 'No fue posible iniciar el pago con Mercado Pago: checkout_payer_email_invalid.',
            ]);

        Http::assertNothingSent();
        $this->assertDatabaseCount('billing_operations', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_production_checkout_rejects_test_buyer_email_from_authenticated_user(): void
    {
        Http::fake();
        $this->productionMode();
        $this->client->forceFill(['email' => 'buyer@testuser.com'])->save();
        $this->actingAs($this->client->fresh());
        $charge = $this->charge('manual', 'Buyer de prueba en producción');

        $this->from(route('admin.subscription'))
            ->post(route('admin.client-checkout.store', $charge), [
                'payer_email' => 'browser@example.com',
            ])
            ->assertRedirect(route('admin.subscription'))
            ->assertSessionHasErrors([
                'checkout' => 'No fue posible iniciar el pago con Mercado Pago: production_payer_required.',
            ]);

        Http::assertNothingSent();
        $this->assertDatabaseCount('billing_operations', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_paid_and_cancelled_charge_posts_fail_before_provider_call(): void
    {
        Http::fake();
        $paid = $this->charge('manual', 'Pagado');
        $this->payment($paid, '100.00');
        $cancelled = $this->charge('manual', 'Cancelado');
        $cancelled->update(['status' => 'cancelled']);

        $this->from(route('admin.subscription'))->post(route('admin.client-checkout.store', $paid))
            ->assertRedirect(route('admin.subscription'))->assertSessionHasErrors('checkout');
        $this->from(route('admin.subscription'))->post(route('admin.client-checkout.store', $cancelled))
            ->assertRedirect(route('admin.subscription'))->assertSessionHasErrors('checkout');

        Http::assertNothingSent();
        $this->assertDatabaseCount('billing_operations', 0);
    }

    public function test_generic_billing_failure_is_logged_and_shown_only_beside_submitted_charge(): void
    {
        Http::fake();
        Log::spy();
        config(['mercadopago.back_url' => 'http://insecure.example.test']);
        $charge = $this->charge('subscription', 'Mensualidad observable');
        $other = $this->charge('manual', 'Otro cargo elegible');
        $operation = $this->operation($charge, 'completed');
        $subscriptionBefore = $this->a->currentSubscription->fresh()->toArray();

        $this->from(route('admin.subscription'))
            ->post(route('admin.client-checkout.store', $charge), ['_form' => 'client-checkout-'.$charge->id])
            ->assertRedirect(route('admin.subscription'))
            ->assertSessionHasErrors([
                'checkout' => 'No fue posible iniciar el pago con Mercado Pago: https_back_url_required.',
            ]);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $event, array $context) => $event === 'billing.client_checkout'
            && $context === [
                'charge_id' => $charge->id,
                'organization_id' => $this->a->id,
                'result' => 'https_back_url_required',
                'operation_id' => $operation->id,
            ]);
        $html = $this->get(route('admin.subscription'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'No fue posible iniciar el pago con Mercado Pago: https_back_url_required.'));
        $this->assertStringContainsString(route('admin.client-checkout.store', $other), $html);
        $this->assertSame($subscriptionBefore, $this->a->currentSubscription->fresh()->toArray());
        $this->assertSame(10000, $charge->fresh()->load('payments')->balanceCents());
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('billing_operations', 1);
        Http::assertNothingSent();
    }

    public function test_provider_http_failure_logs_only_safe_context_and_shows_public_code(): void
    {
        Log::spy();
        $charge = $this->charge('manual', 'Proveedor observable');
        Http::fake(fn (Request $request) => Http::response([
            'error' => 'forbidden',
            'message' => 'Forbidden for buyer@example.test using TEST-secret and APP_USR-secret',
            'status' => 403,
            'access_token' => 'TEST-must-not-be-logged',
            'authorization' => 'Bearer APP_USR-must-not-be-logged',
        ], 403));

        $this->from(route('admin.subscription'))
            ->post(route('admin.client-checkout.store', $charge), ['_form' => 'client-checkout-'.$charge->id])
            ->assertRedirect(route('admin.subscription'))
            ->assertSessionHasErrors([
                'checkout' => 'No fue posible iniciar el pago con Mercado Pago: provider_http_403.',
            ]);

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $event, array $context) use ($charge) {
            $encoded = json_encode($context);

            return $event === 'billing.client_checkout'
                && $context['charge_id'] === $charge->id
                && $context['organization_id'] === $this->a->id
                && $context['result'] === 'provider_http_403'
                && $context['http_status'] === 403
                && $context['endpoint'] === '/users/me'
                && $context['error'] === 'forbidden'
                && str_contains($context['message'], '[redacted-email]')
                && ! str_contains($encoded, 'buyer@example.test')
                && ! str_contains($encoded, 'TEST-secret')
                && ! str_contains($encoded, 'APP_USR-secret')
                && ! str_contains(strtolower($encoded), 'access_token')
                && ! str_contains(strtolower($encoded), 'authorization');
        });
        $this->get(route('admin.subscription'))->assertOk()->assertSee('provider_http_403');
        $this->assertDatabaseCount('billing_operations', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(10000, $charge->fresh()->load('payments')->balanceCents());
        $this->assertSame(1, Http::recorded()->count());
        $this->assertSame('GET', Http::recorded()->first()[0]->method());
    }

    public function test_get_cannot_create_checkout(): void
    {
        Http::fake();
        $charge = $this->charge('manual', 'Sólo POST');

        $this->get(route('admin.client-checkout.store', $charge))->assertMethodNotAllowed();

        Http::assertNothingSent();
        $this->assertDatabaseCount('billing_operations', 0);
    }

    public function test_return_route_reads_local_state_without_creating_payment(): void
    {
        Http::fake();
        $charge = $this->charge('manual', 'Confirmación local');

        $this->withSession(['client_checkout_charge_id' => $charge->id])
            ->get(route('admin.client-checkout.return'))
            ->assertOk()->assertSee('Estamos confirmando tu pago');

        Http::assertNothingSent();
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(10000, $charge->fresh()->load('payments')->balanceCents());
    }

    public function test_legacy_reused_order_relays_admin_return_to_client_status_page(): void
    {
        $this->fakeGateway();
        $charge = $this->charge('manual', 'Checkout histórico');
        $operation = $this->operation($charge, 'completed');

        $this->post(route('admin.client-checkout.store', $charge))->assertRedirect('https://sandbox.mercadopago.test/'.$operation->id);
        $this->get(route('admin.home'))->assertRedirect(route('admin.client-checkout.return'));
        $this->get(route('admin.home'))->assertRedirect(route('admin.dashboard'));

        $this->assertSame(0, $this->orderPostCount());
        $this->assertDatabaseCount('billing_operations', 1);
        $this->assertDatabaseCount('payments', 0);
    }

    private function fakeGateway(): void
    {
        Http::fake(function (Request $request) {
            if (parse_url($request->url(), PHP_URL_PATH) === '/users/me') {
                return Http::response([
                    'id' => (int) config('mercadopago.account_id'),
                    'live_mode' => config('mercadopago.environment') === 'production',
                ]);
            }
            if ($request->method() === 'GET') {
                $operation = BillingOperation::where('provider_resource_id', basename(parse_url($request->url(), PHP_URL_PATH)))->firstOrFail();

                return Http::response($this->remoteOrder($operation));
            }
            $operation = BillingOperation::findOrFail($request['external_reference']);

            return Http::response($this->remoteOrder($operation, $request['total_amount']), 201);
        });
    }

    private function remoteOrder(BillingOperation $operation, ?string $amount = null): array
    {
        $amount ??= number_format(($operation->request_data['amount_cents'] ?? 10000) / 100, 2, '.', '');

        return [
            'id' => $operation->provider_resource_id ?: 'ORD_'.$operation->id,
            'status' => 'created',
            'status_detail' => 'ready',
            'checkout_url' => config('mercadopago.environment') === 'production'
                ? 'https://www.mercadopago.com/checkout/'.$operation->id
                : 'https://sandbox.mercadopago.test/'.$operation->id,
            'external_reference' => $operation->id,
            'total_amount' => $amount,
            'currency' => 'MXN',
            'user_id' => (string) config('mercadopago.account_id'),
            'live_mode' => config('mercadopago.environment') === 'production',
        ];
    }

    private function charge(string $kind, string $concept): Charge
    {
        return $this->a->charges()->create([
            'subscription_id' => $kind === 'subscription' ? $this->a->currentSubscription->id : null,
            'kind' => $kind,
            'amount' => '100.00',
            'currency' => 'MXN',
            'due_date' => '2026-10-05',
            'status' => 'pending',
            'concept' => $concept,
        ]);
    }

    private function payment(Charge $charge, string $amount): Payment
    {
        return $charge->payments()->create([
            'organization_id' => $charge->organization_id,
            'subscription_id' => $charge->subscription_id,
            'amount' => $amount,
            'currency' => 'MXN',
            'paid_at' => now(),
            'payment_method' => 'transfer',
            'concept' => 'Pago existente',
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    private function operation(Charge $charge, string $status): BillingOperation
    {
        $id = (string) Str::uuid();
        $orderId = 'ORD_'.$id;
        $requestData = [
            'charge_id' => $charge->id,
            'organization_id' => $charge->organization_id,
            'amount_cents' => $charge->balanceCents(),
            'balance_snapshot_cents' => $charge->balanceCents(),
            'currency' => 'MXN',
            'concept' => $charge->concept,
            'external_reference' => $id,
            'checkout_attempt' => 1,
        ];
        if ($status === 'completed') {
            $requestData['provider_result'] = [
                'id' => $orderId, 'status' => 'created', 'status_detail' => 'ready',
                'checkout_url' => 'https://sandbox.mercadopago.test/'.$id,
                'external_reference' => $id, 'amount' => '100.00', 'currency' => 'MXN',
            ];
        }

        return BillingOperation::create([
            'id' => $id,
            'organization_id' => $charge->organization_id,
            'charge_id' => $charge->id,
            'provider' => 'mercadopago',
            'provider_environment' => (string) config('mercadopago.environment'),
            'provider_account_id' => (string) config('mercadopago.account_id'),
            'kind' => BillingOperation::KIND_CREATE_CHECKOUT,
            'status' => $status,
            'idempotency_key' => hash('sha256', $id),
            'request_data' => $requestData,
            'provider_resource_id' => $status === 'completed' ? $orderId : null,
            'attempts' => 1,
            'completed_at' => $status === 'completed' ? now() : null,
        ]);
    }

    private function orderPostCount(): int
    {
        return Http::recorded(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://api.mercadopago.com/v1/orders')->count();
    }

    private function productionMode(): void
    {
        config([
            'mercadopago.environment' => 'production',
            'mercadopago.credential_type' => 'production',
            'mercadopago.account_id' => '2002',
            'mercadopago.access_token' => 'APP_USR-fake-production-token',
            'mercadopago.back_url' => 'https://acerca.mx',
            'mercadopago.production_organization_ids' => [$this->a->id],
            'mercadopago.checkout_enabled' => true,
        ]);
    }
}
