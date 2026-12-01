<?php

namespace Tests\Feature;

use App\Models\BillingOperation;
use App\Models\Charge;
use App\Models\Organization;
use App\Models\Payment;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class ClientDashboardFinancialTest extends TestCase
{
    use CreatesSaas { setUp as private setUpSaas; }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpSaas();
        $this->actingAs($this->client);
        $this->sandboxCheckout();
        Http::preventStrayRequests();
    }

    public function test_dashboard_shows_current_financial_state_without_checkout_action_when_balance_is_zero(): void
    {
        $response = $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Estado financiero')
            ->assertSee('Al corriente')
            ->assertSee('No tienes pagos pendientes.')
            ->assertSee('$0.00 MXN')
            ->assertDontSee('Pagar ahora')
            ->assertDontSee('Ver cargos pendientes');

        $financial = $this->financial($response);
        $this->assertSame('Al corriente', $financial['status_label']);
        $this->assertSame('No tienes pagos pendientes.', $financial['message']);
        $this->assertSame(0, $financial['balance']['cents']);
        $this->assertSame(0, $financial['balance']['pending_count']);
        $this->assertSame([], collect($financial['charges'])->all());
        $this->assertNull($financial['action_charge_id']);
        $this->assertNull($financial['action_page']);
        $this->assertFalse($financial['checkout_available']);
        Http::assertNothingSent();
    }

    public function test_dashboard_shows_one_eligible_charge_and_pay_now_anchor(): void
    {
        $charge = $this->charge($this->a, [
            'amount' => '449.00',
            'due_date' => '2026-10-26',
            'concept' => 'Mensualidad Conversión',
        ]);

        $response = $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Pago pendiente')
            ->assertSee('$449.00 MXN')
            ->assertSee('1 cargo pendiente')
            ->assertSee('Mensualidad Conversión')
            ->assertSee('Pagar ahora');

        $financial = $this->financial($response);
        $this->assertSame(44900, $financial['balance']['cents']);
        $this->assertSame(1, $financial['balance']['pending_count']);
        $this->assertSame([$charge->id], collect($financial['charges'])->pluck('id')->all());
        $row = collect($financial['charges'])->first();
        $this->assertSame('Cargo extraordinario', $row['kind_label']);
        $this->assertSame('$449.00 MXN', $row['balance']);
        $this->assertSame('Pendiente', $row['status_label']);
        $this->assertSame('26 octubre 2026', $row['due']);
        $this->assertSame($charge->id, $financial['action_charge_id']);
        $this->assertSame(1, $financial['action_page']);
        $this->assertTrue($financial['checkout_available']);

        $href = $this->chargeHref($charge);
        $dom = $this->dom($response);
        $this->assertSame(1, $dom->query('//a[@href="'.$href.'"][contains(normalize-space(.), "Pagar ahora")]')->length);
        $this->assertStringNotContainsString(route('admin.client-checkout.store', $charge), $response->getContent());
        Http::assertNothingSent();
    }

    public function test_dashboard_totals_all_outstanding_charges_and_orders_three_most_relevant(): void
    {
        $overdue = $this->charge($this->a, [
            'amount' => '10.00', 'due_date' => '2026-10-01', 'concept' => 'Cargo vencido',
        ]);
        $nearestOlder = $this->charge($this->a, [
            'amount' => '20.00', 'due_date' => '2026-10-06', 'concept' => 'Cargo próximo antiguo',
        ]);
        $nearestOlder->forceFill(['created_at' => now()->subDays(3)])->save();
        $nearestRecent = $this->charge($this->a, [
            'amount' => '30.00', 'due_date' => '2026-10-06', 'concept' => 'Cargo próximo reciente',
        ]);
        $nearestRecent->forceFill(['created_at' => now()->subDay()])->save();
        $later = $this->charge($this->a, [
            'amount' => '40.00', 'due_date' => '2026-10-07', 'concept' => 'Cargo posterior fuera del resumen',
        ]);

        $response = $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('$100.00 MXN')
            ->assertSee('4 cargos pendientes')
            ->assertSeeInOrder(['Cargo vencido', 'Cargo próximo antiguo', 'Cargo próximo reciente'])
            ->assertDontSee('Cargo posterior fuera del resumen');

        $financial = $this->financial($response);
        $this->assertSame(10000, $financial['balance']['cents']);
        $this->assertSame(4, $financial['balance']['pending_count']);
        $this->assertSame(
            [$overdue->id, $nearestOlder->id, $nearestRecent->id],
            collect($financial['charges'])->pluck('id')->all(),
        );
        $this->assertCount(3, $financial['charges']);
        $this->assertSame($overdue->id, $financial['action_charge_id']);
        $this->assertNotContains($later->id, collect($financial['charges'])->pluck('id')->all());
        Http::assertNothingSent();
    }

    public function test_paid_charge_is_excluded_from_dashboard_balance_count_and_preview(): void
    {
        $paid = $this->charge($this->a, [
            'amount' => '70.00', 'concept' => 'Cargo completamente liquidado',
        ]);
        $this->payment($paid, '70.00');
        $pending = $this->charge($this->a, [
            'amount' => '30.00', 'concept' => 'Cargo todavía pendiente',
        ]);

        $response = $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('$30.00 MXN')
            ->assertSee('1 cargo pendiente')
            ->assertSee('Cargo todavía pendiente')
            ->assertDontSee('Cargo completamente liquidado');

        $financial = $this->financial($response);
        $this->assertSame(3000, $financial['balance']['cents']);
        $this->assertSame(1, $financial['balance']['pending_count']);
        $this->assertSame([$pending->id], collect($financial['charges'])->pluck('id')->all());
        Http::assertNothingSent();
    }

    public function test_blocked_production_organization_keeps_financial_summary_but_uses_details_fallback(): void
    {
        $this->productionCheckout();
        $this->a->forceFill(['mercadopago_checkout_blocked' => true])->save();
        $charge = $this->charge($this->a, [
            'amount' => '129.00', 'concept' => 'Cargo visible con pago bloqueado',
        ]);

        $response = $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('$129.00 MXN')
            ->assertSee('Cargo visible con pago bloqueado')
            ->assertSee('Ver cargos pendientes')
            ->assertDontSee('Pagar ahora')
            ->assertDontSee('organization_checkout_blocked')
            ->assertDontSee('ProviderScope');

        $financial = $this->financial($response);
        $this->assertSame(12900, $financial['balance']['cents']);
        $this->assertSame($charge->id, $financial['action_charge_id']);
        $this->assertFalse($financial['checkout_available']);
        $this->assertSame(1, $this->dom($response)->query('//a[@href="'.$this->chargeHref($charge).'"][contains(normalize-space(.), "Ver cargos pendientes")]')->length);
        Http::assertNothingSent();
    }

    public function test_global_checkout_kill_switch_keeps_financial_summary_but_uses_details_fallback(): void
    {
        $this->productionCheckout(false);
        $charge = $this->charge($this->a, [
            'amount' => '49.00', 'concept' => 'Cargo visible con Checkout apagado',
        ]);

        $response = $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('$49.00 MXN')
            ->assertSee('Cargo visible con Checkout apagado')
            ->assertSee('Ver cargos pendientes')
            ->assertDontSee('Pagar ahora')
            ->assertDontSee('checkout_disabled');

        $financial = $this->financial($response);
        $this->assertSame(4900, $financial['balance']['cents']);
        $this->assertSame($charge->id, $financial['action_charge_id']);
        $this->assertFalse($financial['checkout_available']);
        $this->assertSame(1, $this->dom($response)->query('//a[@href="'.$this->chargeHref($charge).'"][contains(normalize-space(.), "Ver cargos pendientes")]')->length);
        Http::assertNothingSent();
    }

    public function test_production_active_unblocked_organization_shows_pay_now_without_legacy_allowlist(): void
    {
        $this->productionCheckout();
        config(['mercadopago.production_organization_ids' => []]);
        $charge = $this->charge($this->a, [
            'amount' => '79.00', 'concept' => 'Cargo productivo elegible',
        ]);

        $response = $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Cargo productivo elegible')
            ->assertSee('Pagar ahora')
            ->assertDontSee('Ver cargos pendientes');

        $financial = $this->financial($response);
        $this->assertSame($charge->id, $financial['action_charge_id']);
        $this->assertTrue($financial['checkout_available']);
        $this->assertSame(1, $this->dom($response)->query('//a[@href="'.$this->chargeHref($charge).'"][contains(normalize-space(.), "Pagar ahora")]')->length);
        Http::assertNothingSent();
    }

    public function test_organization_viewer_sees_balance_but_never_pay_now(): void
    {
        $this->role('organization_viewer');
        $charge = $this->charge($this->a, [
            'amount' => '61.00', 'concept' => 'Cargo visible para consulta',
        ]);

        $response = $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('$61.00 MXN')
            ->assertSee('Cargo visible para consulta')
            ->assertSee('Ver cargos pendientes')
            ->assertDontSee('Pagar ahora');

        $financial = $this->financial($response);
        $this->assertSame($charge->id, $financial['action_charge_id']);
        $this->assertFalse($financial['checkout_available']);
        Http::assertNothingSent();
    }

    public function test_pay_now_can_target_an_eligible_charge_beyond_the_three_item_preview(): void
    {
        foreach (range(1, 3) as $number) {
            $charge = $this->charge($this->a, [
                'due_date' => '2026-10-0'.$number,
                'concept' => 'Cargo incierto '.$number,
            ]);
            $this->uncertainOperation($charge);
        }
        $eligible = $this->charge($this->a, [
            'due_date' => '2026-10-10',
            'concept' => 'Cargo elegible fuera del resumen',
        ]);

        $response = $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Pago disponible para')
            ->assertSee('Cargo elegible fuera del resumen')
            ->assertSee('Pagar ahora');

        $financial = $this->financial($response);
        $this->assertSame($eligible->id, $financial['action_charge_id']);
        $this->assertFalse($financial['action_charge_in_preview']);
        $this->assertTrue($financial['checkout_available']);
        $this->assertSame(1, $this->dom($response)->query('//a[@href="'.$this->chargeHref($eligible).'"][contains(normalize-space(.), "Pagar ahora")]')->length);
        Http::assertNothingSent();
    }

    public function test_my_plan_exposes_one_semantic_anchor_for_dashboard_charge(): void
    {
        $charge = $this->charge($this->a, [
            'amount' => '88.00', 'due_date' => '2026-10-01', 'concept' => 'Cargo con destino semántico',
        ]);
        foreach (range(1, 10) as $number) {
            $this->charge($this->a, [
                'amount' => '1.00',
                'due_date' => '2026-10-20',
                'concept' => 'Cargo posterior '.$number,
            ]);
        }
        $dashboard = $this->get(route('admin.dashboard'))->assertOk();
        $financial = $this->financial($dashboard);

        $this->assertSame($charge->id, $financial['action_charge_id']);
        $this->assertSame(2, $financial['action_page']);
        $this->assertSame(1, $this->dom($dashboard)->query('//a[@href="'.$this->chargeHref($charge, 2).'"]')->length);

        $subscription = $this->get(route('admin.subscription', ['charges_page' => 2]))->assertOk();
        $this->assertSame(1, $this->dom($subscription)->query('//article[@id="charge-'.$charge->id.'"]')->length);
        Http::assertNothingSent();
    }

    public function test_dashboard_financial_summary_is_tenant_scoped(): void
    {
        $own = $this->charge($this->a, [
            'amount' => '49.00', 'concept' => 'Cargo financiero propio',
        ]);
        $this->charge($this->b, [
            'amount' => '999.00', 'concept' => 'CARGO FINANCIERO AJENO',
        ]);

        $response = $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('$49.00 MXN')
            ->assertSee('Cargo financiero propio')
            ->assertDontSee('$999.00 MXN')
            ->assertDontSee('CARGO FINANCIERO AJENO');

        $financial = $this->financial($response);
        $this->assertSame(4900, $financial['balance']['cents']);
        $this->assertSame(1, $financial['balance']['pending_count']);
        $this->assertSame([$own->id], collect($financial['charges'])->pluck('id')->all());
        Http::assertNothingSent();
    }

    private function charge(Organization $organization, array $overrides = []): Charge
    {
        return $organization->charges()->create(array_merge([
            'subscription_id' => null,
            'kind' => 'manual',
            'amount' => '100.00',
            'currency' => 'MXN',
            'due_date' => '2026-10-10',
            'status' => 'pending',
            'concept' => 'Cargo financiero',
        ], $overrides));
    }

    private function payment(Charge $charge, string $amount): Payment
    {
        return $charge->payments()->create([
            'organization_id' => $charge->organization_id,
            'subscription_id' => $charge->subscription_id,
            'amount' => $amount,
            'currency' => $charge->currency,
            'paid_at' => now(),
            'payment_method' => 'transfer',
            'concept' => 'Pago existente',
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    private function uncertainOperation(Charge $charge): BillingOperation
    {
        $id = (string) Str::uuid();

        return BillingOperation::create([
            'id' => $id,
            'organization_id' => $charge->organization_id,
            'charge_id' => $charge->id,
            'provider' => 'mercadopago',
            'provider_environment' => (string) config('mercadopago.environment'),
            'provider_account_id' => (string) config('mercadopago.account_id'),
            'kind' => BillingOperation::KIND_CREATE_CHECKOUT,
            'status' => 'uncertain',
            'idempotency_key' => hash('sha256', $id),
            'request_data' => [],
            'attempts' => 1,
        ]);
    }

    private function sandboxCheckout(): void
    {
        config([
            'mercadopago.enabled' => true,
            'mercadopago.checkout_enabled' => true,
            'mercadopago.environment' => 'sandbox',
            'mercadopago.credential_type' => 'test',
            'mercadopago.account_id' => '1001',
            'mercadopago.access_token' => 'TEST-dashboard-financial',
            'mercadopago.back_url' => 'https://example.test/admin',
            'mercadopago.sandbox_organization_ids' => [$this->a->id],
        ]);
    }

    private function productionCheckout(bool $enabled = true): void
    {
        config([
            'mercadopago.enabled' => true,
            'mercadopago.checkout_enabled' => $enabled,
            'mercadopago.environment' => 'production',
            'mercadopago.credential_type' => 'production',
            'mercadopago.account_id' => '2002',
            'mercadopago.access_token' => 'APP_USR-dashboard-financial-production',
            'mercadopago.back_url' => 'https://acerca.mx',
            'mercadopago.production_organization_ids' => [],
        ]);
    }

    private function financial(TestResponse $response): array
    {
        return $response->viewData('financial');
    }

    private function chargeHref(Charge $charge, int $page = 1): string
    {
        $parameters = $page > 1 ? ['charges_page' => $page] : [];

        return route('admin.subscription', $parameters).'#charge-'.$charge->id;
    }

    private function dom(TestResponse $response): DOMXPath
    {
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }
}
