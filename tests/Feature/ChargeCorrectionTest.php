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

class ChargeCorrectionTest extends TestCase
{
    use CreatesSaas {
        setUp as private setUpSaas;
    }
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        $this->setUpSaas();
        $this->travelTo(CarbonImmutable::parse('2026-09-27 10:00', config('acerca.timezone')));
        $this->admin = User::factory()->superAdmin()->create();
        $this->actingAs($this->admin);
    }

    public function test_unpaid_extraordinary_charge_can_correct_amount_concept_due_date_and_effective_status(): void
    {
        $charge = $this->charge('manual', '80.00', now()->subDay()->toDateString());
        $this->assertSame('overdue', $charge->displayStatus());

        $this->put(route('admin.charges.update', [$this->a, $charge]), $this->data('manual', null, '95.50', '2026-10-10', 'Placa corregida'))
            ->assertRedirect()->assertSessionHasNoErrors();

        $charge->refresh()->load('payments');
        $this->assertSame('95.50', $charge->amount);
        $this->assertSame('Placa corregida', $charge->concept);
        $this->assertSame('2026-10-10', $charge->due_date->toDateString());
        $this->assertSame('pending', $charge->displayStatus());
    }

    public function test_unpaid_charge_can_change_between_extraordinary_and_contractual(): void
    {
        $subscription = $this->a->currentSubscription;
        $subscription->update(['amount' => '100.00', 'currency' => 'MXN']);
        $charge = $this->charge('manual', '100.00');

        $this->put(route('admin.charges.update', [$this->a, $charge]), $this->data('subscription', $subscription->id))
            ->assertSessionHasNoErrors();
        $this->assertSame('subscription', $charge->fresh()->kind);
        $this->assertSame($subscription->id, $charge->fresh()->subscription_id);

        $this->put(route('admin.charges.update', [$this->a, $charge]), $this->data('manual'))
            ->assertSessionHasNoErrors();
        $this->assertSame('manual', $charge->fresh()->kind);
        $this->assertNull($charge->fresh()->subscription_id);
        $this->assertNull($charge->fresh()->period_start);

        $this->put(route('admin.charges.update', [$this->a, $charge]), $this->data('subscription', $subscription->id, '99.00'))
            ->assertSessionHasErrors('amount');
    }

    public function test_foreign_subscription_and_cross_tenant_charge_are_rejected(): void
    {
        $charge = $this->charge();
        $this->put(route('admin.charges.update', [$this->a, $charge]), $this->data('subscription', $this->b->currentSubscription->id))
            ->assertNotFound();

        $this->put(route('admin.charges.update', [$this->b, $charge]), $this->data())
            ->assertSessionHasErrors('charge');
        $this->assertSame('Captura', $charge->fresh()->concept);
    }

    public function test_waiver_blocks_direct_edit_and_cancellation_even_when_request_bypasses_ui(): void
    {
        $charge = $this->charge('manual', '100.00');
        app(\App\Services\ChargeWaiverService::class)->waive($charge, ['amount' => '40.00',
            'reason' => 'LAB immutable adjustment', 'grants_coverage' => false,
            'idempotency_key' => (string) Str::uuid()], $this->admin->id);
        $this->put(route('admin.charges.update', [$this->a, $charge]), $this->data('manual', null, '10.00'))
            ->assertSessionHasErrors('charge');
        $this->assertSame('100.00', $charge->fresh()->amount);
        try {
            app(BillingService::class)->cancelCharge($charge);
            $this->fail('Cancellation must preserve financial adjustments.');
        } catch (\Illuminate\Validation\ValidationException $error) {
            $this->assertArrayHasKey('charge', $error->errors());
        }
        $this->assertSame(6000, $charge->fresh()->balanceCents());
        $this->assertSame(1, $charge->adjustments()->count());
    }

    public function test_uncertain_checkout_blocks_edit_and_cancellation_without_erasing_provider_recovery(): void
    {
        $charge = $this->charge('subscription');
        $operation = $charge->billingOperations()->create(['id' => (string) Str::uuid(),
            'organization_id' => $this->a->id, 'subscription_id' => $charge->subscription_id,
            'provider' => 'mercadopago', 'provider_environment' => 'sandbox', 'provider_account_id' => 'test',
            'kind' => \App\Models\BillingOperation::KIND_CREATE_CHECKOUT, 'status' => 'uncertain',
            'idempotency_key' => (string) Str::uuid(), 'request_data' => [], 'attempts' => 1]);
        $this->put(route('admin.charges.update', [$this->a, $charge]), $this->data('manual'))
            ->assertSessionHasErrors('charge');
        try {
            app(BillingService::class)->cancelCharge($charge);
            $this->fail('Uncertain provider checkout must be reconciled before cancellation.');
        } catch (\Illuminate\Validation\ValidationException $error) {
            $this->assertArrayHasKey('charge', $error->errors());
        }
        $this->assertSame('uncertain', $operation->fresh()->status);
        $this->assertSame('pending', $charge->fresh()->status);
        $this->assertSame('subscription', $charge->fresh()->kind);
    }

    public function test_any_payment_blocks_direct_edit_without_changing_history(): void
    {
        foreach ([['25.00', 'manual'], ['100.00', 'subscription']] as [$paid, $kind]) {
            $charge = $this->charge($kind);
            $payment = $this->payment($charge, $paid);

            $this->put(route('admin.charges.update', [$this->a, $charge]), $this->data(amount: '120.00', concept: 'Alterado'))
                ->assertSessionHasErrors('charge');

            $this->assertSame('100.00', $charge->fresh()->amount);
            $this->assertSame('Captura', $charge->fresh()->concept);
            $this->assertDatabaseHas('payments', ['id' => $payment->id, 'amount' => $paid]);
        }
    }

    public function test_materialized_cancelled_and_provider_charges_are_not_editable(): void
    {
        $materialized = $this->charge('subscription');
        $materialized->update(['period_start' => now(), 'period_end' => now()->addMonth()]);
        $cancelled = $this->charge();
        app(BillingService::class)->cancelCharge($cancelled);
        $provider = $this->charge('subscription');
        $provider->update(['provider' => 'mercadopago', 'provider_environment' => 'sandbox',
            'provider_account_id' => '123', 'provider_invoice_id' => 'invoice-test']);

        foreach ([$materialized, $cancelled, $provider] as $charge) {
            $this->put(route('admin.charges.update', [$this->a, $charge]), $this->data())
                ->assertSessionHasErrors('charge');
            $this->assertFalse($charge->fresh()->load('payments')->isDirectlyEditable());
        }
    }

    public function test_edit_action_is_only_rendered_for_editable_charge(): void
    {
        $editable = $this->charge();
        $locked = $this->charge();
        $this->payment($locked, '10.00');

        $response = $this->get(route('admin.organizations.show', $this->a))->assertOk();
        $response->assertSee(route('admin.charges.update', [$this->a, $editable]), false)
            ->assertDontSee(route('admin.charges.update', [$this->a, $locked]), false);
    }

    private function charge(string $kind = 'manual', string $amount = '100.00', ?string $dueDate = null): Charge
    {
        return Charge::create(['organization_id' => $this->a->id,
            'subscription_id' => $kind === 'subscription' ? $this->a->currentSubscription->id : null,
            'kind' => $kind, 'amount' => $amount, 'currency' => 'MXN',
            'due_date' => $dueDate ?? '2026-10-01', 'status' => 'pending', 'concept' => 'Captura']);
    }

    private function payment(Charge $charge, string $amount): Payment
    {
        return Payment::create(['organization_id' => $charge->organization_id, 'subscription_id' => $charge->subscription_id,
            'charge_id' => $charge->id, 'amount' => $amount, 'currency' => 'MXN', 'paid_at' => now(),
            'payment_method' => 'transfer', 'concept' => 'Abono', 'created_by' => $this->admin->id,
            'idempotency_key' => (string) Str::uuid()]);
    }

    private function data(string $kind = 'manual', ?int $subscriptionId = null, string $amount = '100.00',
        string $dueDate = '2026-10-01', string $concept = 'Corregido'): array
    {
        return ['kind' => $kind, 'subscription_id' => $subscriptionId, 'amount' => $amount,
            'due_date' => $dueDate, 'concept' => $concept];
    }
}
