<?php

namespace Tests\Feature;

use App\Models\BillingOperation;
use App\Models\Charge;
use App\Models\ChargeAdjustment;
use App\Models\User;
use App\Services\ChargeSummaryQuery;
use App\Services\ChargeWaiverService;
use App\Services\ManualPaymentApplicationService;
use App\Services\SubscriptionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class ChargeWaiverTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function charge(string $kind = 'manual'): Charge
    {
        return Charge::create([
            'organization_id' => $this->a->id, 'subscription_id' => $kind === 'subscription' ? $this->a->currentSubscription->id : null,
            'created_by' => User::factory()->superAdmin()->create()->id, 'kind' => $kind, 'amount' => '100.00', 'currency' => 'MXN',
            'due_date' => now()->toDateString(), 'status' => 'pending', 'concept' => 'Cargo de prueba',
        ]);
    }

    private function waiverData(array $overrides = []): array
    {
        return array_merge(['amount' => '100.00', 'reason' => 'Ajuste autorizado por revisión', 'grants_coverage' => '0',
            'idempotency_key' => (string) Str::uuid()], $overrides);
    }

    public function test_condonation_is_an_immutable_non_cash_adjustment_and_replay_is_idempotent(): void
    {
        $charge = $this->charge();
        $admin = User::factory()->superAdmin()->create();
        $data = $this->waiverData();
        $adjustment = app(ChargeWaiverService::class)->waive($charge, $data, $admin->id);
        $replayed = app(ChargeWaiverService::class)->waive($charge, $data, $admin->id);

        $this->assertSame($adjustment->id, $replayed->id);
        $this->assertSame(0, $charge->fresh()->balanceCents());
        $this->assertSame(0, $charge->payments()->count());
        $this->assertSame(1, ChargeAdjustment::where('charge_id', $charge->id)->count());
        $this->assertFalse($adjustment->grants_coverage);
        $this->assertSame(0, app(ChargeSummaryQuery::class)->query()->findOrFail($charge->id)->paidCents());
        $this->assertSame('waived', app(ChargeSummaryQuery::class)->query()->findOrFail($charge->id)->displayStatus());
    }

    public function test_full_contractual_waiver_requires_renewal_authority_and_uses_shared_coverage_rules(): void
    {
        $subscription = $this->a->currentSubscription;
        $subscription->update(['status' => 'expired', 'starts_at' => now()->subMonths(3), 'paid_through' => now()->subDay(), 'renews_at' => now()->subDay(), 'grace_ends_at' => now()->subDay()]);
        $charge = $this->charge('subscription');
        $admin = User::factory()->superAdmin()->create();
        $result = app(ChargeWaiverService::class)->waive($charge, $this->waiverData(['grants_coverage' => '1']), $admin->id);

        $this->assertTrue($result->grants_coverage);
        $this->assertNotNull($charge->fresh()->period_start);
        $this->assertNotNull($charge->fresh()->period_end);
        $this->assertSame('active', $subscription->fresh()->status);
        $this->assertTrue(app(SubscriptionStatusService::class)->canUsePublicServices($this->a->fresh()));
        $this->assertSame(0, $charge->fresh()->payments()->count(), 'Coverage by condonation must not become a payment or income.');
    }

    public function test_coverage_grant_is_rejected_for_administratively_suspended_or_ambiguous_charges(): void
    {
        $subscription = $this->a->currentSubscription;
        $subscription->update(['status' => 'suspended']);
        $charge = $this->charge('subscription');
        try {
            app(ChargeWaiverService::class)->waive($charge, $this->waiverData(['grants_coverage' => '1']), User::factory()->superAdmin()->create()->id);
            $this->fail('Expected a suspended subscription waiver with coverage to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('grants_coverage', $exception->errors());
        }

        $subscription->update(['status' => 'active']);
        $charge->billingOperations()->create(['id' => (string) Str::uuid(), 'organization_id' => $this->a->id,
            'subscription_id' => $subscription->id, 'provider' => 'mercadopago', 'provider_environment' => 'sandbox',
            'provider_account_id' => 'test', 'kind' => BillingOperation::KIND_CREATE_CHECKOUT, 'status' => 'uncertain',
            'idempotency_key' => (string) Str::uuid(), 'request_data' => [], 'attempts' => 1]);
        try {
            app(ManualPaymentApplicationService::class)->registerAndApply($charge, ['amount' => '10.00', 'paid_at' => now()->toDateString(),
                'payment_method' => 'transfer', 'concept' => 'Pago de prueba', 'idempotency_key' => (string) Str::uuid()], User::factory()->superAdmin()->create()->id);
            $this->fail('Expected a manual payment to be rejected while a provider payment is ambiguous.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('charge', $exception->errors());
        }
        try {
            app(ChargeWaiverService::class)->waive($charge, $this->waiverData(), User::factory()->superAdmin()->create()->id);
            $this->fail('Expected a waiver with an ambiguous provider operation to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('charge', $exception->errors());
        }
        $this->assertSame(10000, $charge->fresh()->balanceCents());
    }

    public function test_waiver_endpoint_requires_superadmin_and_explicit_coverage_confirmation(): void
    {
        $charge = $this->charge('subscription');
        $route = route('admin.charges.waive', $charge);
        $this->actingAs($this->client)->postJson($route, $this->waiverData())->assertForbidden();

        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->postJson($route, $this->waiverData(['grants_coverage' => '1']))
            ->assertUnprocessable()->assertJsonValidationErrors('coverage_confirmation');
        $this->assertSame(0, ChargeAdjustment::where('charge_id', $charge->id)->count());
        $this->assertSame(10000, $charge->fresh()->balanceCents());
    }

    public function test_http_partial_waiver_without_coverage_does_not_require_coverage_confirmation(): void
    {
        $charge = $this->charge('subscription');
        $before = $this->a->currentSubscription->attributesToArray();
        $admin = User::factory()->superAdmin()->create();
        $data = $this->waiverData(['amount' => '40.00']);
        $this->actingAs($admin)->postJson(route('admin.charges.waive', $charge), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(6000, $charge->fresh()->balanceCents());
        $this->assertSame(0, $charge->payments()->count());
        $this->assertSame($before, $this->a->currentSubscription->fresh()->attributesToArray());
        $this->postJson(route('admin.charges.waive', $charge), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $charge->adjustments()->count());
        $this->get('/admin/organizations/'.$this->a->id.'?section=billing')->assertOk()->assertSee('Sin pagos registrados.');
        $this->get('/admin/organizations/'.$this->a->id.'?section=history')->assertOk()->assertSee('Condonación registrada')->assertSee($data['reason']);
    }
}
