<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Payment;
use App\Models\User;
use App\Services\BillingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class ClientBillingPortalTest extends TestCase
{
    use CreatesSaas { setUp as private setUpSaas; }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpSaas();
        $this->actingAs($this->client);
    }

    public function test_active_portal_explains_plan_coverage_status_and_shared_balance(): void
    {
        $subscription = $this->subscription();
        $subscription->update(['paid_through' => now()->addMonth(), 'grace_ends_at' => now()->addMonth()->addDays(10)]);
        $this->a->charges()->create(['amount' => '349.00', 'due_date' => '2026-10-10', 'concept' => 'Mensualidad octubre']);

        $this->get('/admin/my-subscription')->assertOk()
            ->assertSee('assets/admin/subscription.css', false)
            ->assertSee('Estado del servicio')->assertSee('Saldo pendiente')->assertSee('Plan actual')->assertSee('Próxima renovación')
            ->assertSee('Tu servicio está activo')->assertSee('Plan privado')->assertSee('$100.00 MXN')
            ->assertSee('Mensual')->assertSee('Servicio activo hasta')->assertSee('$349.00 MXN')
            ->assertSee('1 cargo pendiente de pago')->assertSee('Detalles de tu plan')->assertSee('Negocio A')
            ->assertSee('Mensualidad octubre')->assertDontSee('se renovará automáticamente');
    }

    public function test_trial_shows_its_end_without_grace_language(): void
    {
        $this->subscription()->update([
            'status' => 'trial', 'paid_through' => null, 'trial_ends_at' => now()->addDays(15),
            'renews_at' => now()->addDays(15), 'grace_ends_at' => null,
        ]);

        $this->get('/admin/my-subscription')->assertOk()->assertSee('Periodo de prueba')->assertSee('Tu prueba termina')
            ->assertSee('20 octubre 2026')->assertDontSee('Días restantes de gracia')->assertDontSee('Servicios disponibles hasta');
    }

    public function test_past_due_shows_paid_end_grace_days_balance_and_related_charge(): void
    {
        $this->subscription()->update([
            'paid_through' => now()->subDays(4), 'renews_at' => now()->subDays(4), 'grace_ends_at' => now()->addDays(6),
        ]);
        $this->a->charges()->create(['kind' => 'subscription', 'subscription_id' => $this->subscription()->id,
            'amount' => '349.00', 'due_date' => '2026-10-01', 'concept' => 'Renovación octubre']);

        $this->get('/admin/my-subscription')->assertOk()->assertSee('Pago pendiente')
            ->assertSee('La cobertura pagada terminó')->assertSee('1 octubre 2026')
            ->assertSee('Servicios disponibles hasta')->assertSee('11 octubre 2026')
            ->assertSee('Días restantes de gracia')->assertSee('6')->assertSee('$349.00 MXN')->assertSee('Renovación octubre');
    }

    public function test_expired_and_suspended_keep_account_history_visible_with_neutral_language(): void
    {
        $charge = $this->contractCharge('349.00', 'Mensualidad visible');
        $this->payment($charge, '100.00', 'Abono visible', 'REF-CLIENTE');
        $this->subscription()->update([
            'status' => 'expired', 'paid_through' => now()->subMonth(), 'renews_at' => now()->subMonth(),
            'grace_ends_at' => now()->subDays(2),
        ]);

        $this->get('/admin/my-subscription')->assertOk()->assertSee('Servicio pausado')->assertSee('Tu cuenta y tu información permanecen disponibles')
            ->assertSee('Mensualidad visible')->assertSee('Abono visible')->assertSee('Transferencia')->assertSee('REF-CLIENTE');

        $this->subscription()->update(['status' => 'suspended']);
        $this->get('/admin/my-subscription')->assertOk()->assertSee('Suspendido')->assertSee('El servicio se encuentra suspendido')
            ->assertDontSee('motivo administrativo');
    }

    public function test_partial_contract_charge_separates_money_from_coverage(): void
    {
        $subscription = $this->subscription();
        $coverage = $subscription->renews_at;
        $charge = $this->contractCharge('349.00', 'Mensualidad parcial');
        $this->payment($charge, '100.00', 'Primer abono');

        $this->get('/admin/my-subscription')->assertOk()->assertSee('Pago parcial')->assertSee('$349.00 MXN')
            ->assertSee('$100.00 MXN')->assertSee('$249.00 MXN')
            ->assertSee('La cobertura se actualizará cuando este cargo quede completamente pagado')
            ->assertSee($coverage->setTimezone(config('acerca.timezone'))->locale('es')->translatedFormat('j F Y'));
        $this->assertTrue($coverage->equalTo($subscription->fresh()->renews_at));
    }

    public function test_settlement_shows_zero_balance_materialized_period_and_updated_coverage(): void
    {
        $this->subscription()->update(['amount' => '349.00', 'paid_through' => now()->addDays(5), 'renews_at' => now()->addDays(5), 'grace_ends_at' => now()->addDays(15)]);
        $charge = $this->contractCharge('349.00', 'Mensualidad liquidada');
        $billing = app(BillingService::class);
        $billing->pay($charge, $this->paymentFields('100.00', 'Abono uno'), User::factory()->superAdmin()->create()->id);
        $billing->pay($charge->fresh(), $this->paymentFields('249.00', 'Liquidación'), User::factory()->superAdmin()->create()->id);

        $response = $this->get('/admin/my-subscription')->assertOk()->assertSee('Pagado')->assertSee('$0.00 MXN')
            ->assertSee('Periodo de servicio')->assertSee('10 octubre 2026')->assertSee('4 noviembre 2026')
            ->assertSee('Abono uno')->assertSee('Liquidación');
        $response->assertSeeInOrder(['Abono uno', '$100.00 MXN']);
    }

    public function test_extraordinary_charge_is_visible_without_service_period_or_contract_change(): void
    {
        $subscription = $this->subscription();
        $before = [$subscription->status, $subscription->renews_at?->toISOString()];
        $charge = $this->a->charges()->create(['kind' => 'manual', 'amount' => '250.00', 'due_date' => '2026-10-05', 'concept' => 'Placa NFC']);
        $this->payment($charge, '250.00', 'Pago placa');

        $this->get('/admin/my-subscription')->assertOk()->assertSee('Cargo extraordinario')->assertSee('Placa NFC')
            ->assertSeeInOrder(['Placa NFC', 'Periodo de servicio', '—']);
        $this->assertSame($before, [$subscription->fresh()->status, $subscription->fresh()->renews_at?->toISOString()]);
    }

    public function test_expired_reactivation_starts_coverage_on_settling_payment_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00', config('acerca.timezone')));
        $this->subscription()->update([
            'status' => 'expired', 'amount' => '349.00', 'paid_through' => CarbonImmutable::parse('2026-10-01', config('acerca.timezone')),
            'renews_at' => CarbonImmutable::parse('2026-10-01', config('acerca.timezone')), 'grace_ends_at' => CarbonImmutable::parse('2026-10-11', config('acerca.timezone')),
        ]);
        $charge = $this->contractCharge('349.00', 'Reactivación octubre');
        app(BillingService::class)->pay($charge, $this->paymentFields('349.00', 'Pago de reactivación', '2026-10-20'), User::factory()->superAdmin()->create()->id);

        $this->get('/admin/my-subscription')->assertOk()->assertSee('Tu servicio está activo')
            ->assertSee('20 octubre 2026 → 20 noviembre 2026')->assertDontSee('1 octubre 2026 → 1 noviembre 2026');
    }

    public function test_scheduled_cancellation_keeps_service_until_period_end(): void
    {
        $this->subscription()->update([
            'status' => 'cancelled', 'cancel_at_period_end' => true, 'paid_through' => now()->addDays(20),
            'ends_at' => now()->addDays(20),
        ]);

        $this->get('/admin/my-subscription')->assertOk()->assertSee('Cancelación programada')
            ->assertSee('Tu suscripción no se renovará al finalizar el periodo actual')
            ->assertSee('Servicio disponible hasta')->assertSee('25 octubre 2026');
    }

    public function test_missing_contract_is_neutral_and_does_not_invent_plan_or_coverage(): void
    {
        $this->subscription()->update(['is_current' => false]);

        $this->get('/admin/my-subscription')->assertOk()->assertSee('Sin suscripción asociada')
            ->assertSee('No encontramos una suscripción activa')->assertDontSee('Plan privado')->assertDontSee('Servicio activo hasta');
    }

    public function test_multiple_payments_and_tenant_isolation_are_preserved(): void
    {
        $charge = $this->contractCharge('349.00', 'Cargo propio');
        $this->payment($charge, '100.00', 'Abono A', 'AAA-1');
        $this->payment($charge, '100.00', 'Abono B', 'AAA-2');
        $foreign = $this->b->charges()->create(['amount' => '999.00', 'due_date' => '2026-10-05', 'concept' => 'CARGO AJENO']);
        $this->payment($foreign, '500.00', 'PAGO AJENO', 'BBB-1');

        $this->get('/admin/my-subscription')->assertOk()->assertSee('Abono A')->assertSee('Abono B')
            ->assertSee('$200.00 MXN')->assertSee('$149.00 MXN')->assertDontSee('CARGO AJENO')->assertDontSee('PAGO AJENO')->assertDontSee('BBB-1');
    }

    public function test_payment_history_keeps_method_reference_and_independent_pagination(): void
    {
        foreach (range(1, 11) as $number) {
            $charge = $this->a->charges()->create([
                'kind' => $number % 2 ? 'manual' : 'subscription',
                'subscription_id' => $number % 2 ? null : $this->subscription()->id,
                'amount' => '10.00', 'currency' => 'MXN', 'due_date' => '2026-10-05',
                'concept' => 'Cargo paginado '.$number,
            ]);
            $this->payment($charge, '1.00', 'Pago paginado '.$number, 'REF-'.$number);
        }

        $response = $this->get('/admin/my-subscription')->assertOk()
            ->assertSee('Historial de pagos')->assertSee('Método de pago')->assertSee('Transferencia')->assertSee('REF-11');

        $html = $response->getContent();
        $this->assertStringContainsString('charges_page=2', $html);
        $this->assertStringContainsString('payments_page=2', $html);
    }

    private function subscription()
    {
        return $this->a->currentSubscription()->firstOrFail();
    }

    private function contractCharge(string $amount, string $concept): Charge
    {
        return $this->a->charges()->create(['kind' => 'subscription', 'subscription_id' => $this->subscription()->id,
            'amount' => $amount, 'currency' => 'MXN', 'due_date' => '2026-10-05', 'concept' => $concept]);
    }

    private function payment(Charge $charge, string $amount, string $concept, ?string $reference = null): Payment
    {
        return $charge->payments()->create(['organization_id' => $charge->organization_id, 'subscription_id' => $charge->subscription_id,
            'amount' => $amount, 'currency' => 'MXN', 'paid_at' => now(), 'payment_method' => 'transfer',
            'reference' => $reference, 'concept' => $concept, 'idempotency_key' => (string) Str::uuid()]);
    }

    private function paymentFields(string $amount, string $concept, string $date = '2026-10-05'): array
    {
        return ['amount' => $amount, 'paid_at' => $date, 'payment_method' => 'transfer', 'reference' => 'PORTAL-'.Str::random(6),
            'concept' => $concept, 'notes' => null, 'idempotency_key' => (string) Str::uuid()];
    }
}
