<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Services\BillingService;
use App\Services\SubscriptionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class SaasBillingTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    public function test_plan_cards_keep_independent_forms_and_creation_panel_restores_validation_errors(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $response = $this->get('/admin/plans')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(Plan::count(), $xpath->query('//article[contains(@class,"plan-card")]')->length);
        $this->assertSame(Plan::count(), $xpath->query('//details[@class="plan-details"][not(@open)]/summary')->length);
        $this->assertSame(0, $xpath->query('//form//form')->length);
        $this->assertSame(1, $xpath->query('//article//form[@action="'.route('admin.plans.update', $this->plan).'"]')->length);
        $this->assertSame(1, $xpath->query('//article//section//form[@action="'.route('admin.plans.solutions', $this->plan).'"]')->length);
        $this->assertSame(0, $xpath->query('//article//section//form[@action="'.route('admin.mercadopago.plans.sync', $this->plan).'"]')->length);
        $this->assertSame(0, $xpath->query('//article//section//input[@name="trial"]')->length);
        $this->assertSame(0, $xpath->query('//details[contains(@class,"plans-create")][@open]')->length);
        $form = $xpath->query('//details//form[@action="'.route('admin.plans.store').'"]')->item(0);
        $identity = $xpath->query('.//input[@name="_form"]', $form)->item(0)->getAttribute('value');
        $response->assertSeeInOrder(['+ Nuevo plan', 'plan-title-'.$this->plan->id]);
        $this->from('/admin/plans')->post('/admin/plans', ['_form' => $identity, 'name' => 'Nuevo pendiente', 'slug' => $this->plan->slug,
            'price' => '200.00', 'billing_interval' => 'monthly', 'currency' => 'MXN', 'is_active' => 1])->assertSessionHasErrors('slug');
        $html = $this->get('/admin/plans')->assertOk()->assertSee('Nuevo pendiente')->getContent();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $this->assertSame(1, (new \DOMXPath($document))->query('//details[contains(@class,"plans-create")][@open]')->length);
        $this->assertSame(1, Plan::count());
    }

    public function test_existing_plan_expands_after_validation_error_without_changing_its_values(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $identity = hash('sha256', route('admin.plans.update', $this->plan).'|resources/views/admin/saas/plans.blade.php:0');
        $this->from('/admin/plans')->put(route('admin.plans.update', $this->plan), ['_form' => $identity, 'name' => '', 'price' => '-1'])->assertSessionHasErrors('name');
        $html = $this->get('/admin/plans')->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//details[@class="plan-details"][@open]')->length);
        $this->assertSame(0, $xpath->query('//details[@class="plans-create"][@open]')->length);
        $this->assertNotSame('', $this->plan->fresh()->name);
    }

    private function subscription(): Subscription
    {
        return $this->a->subscriptions()->where('is_current', true)->firstOrFail();
    }

    private function charge(array $data = []): Charge
    {
        return app(BillingService::class)->charge($this->a, $data + ['subscription_id' => $this->subscription()->id, 'amount' => '100.00', 'due_date' => '2026-10-04', 'concept' => 'Cuota test']);
    }

    private function payFields(array $data = []): array
    {
        return $data + ['amount' => '40.10', 'paid_at' => '2026-10-05', 'payment_method' => 'transfer', 'concept' => 'Abono', 'reference' => 'REF', 'idempotency_key' => (string) Str::uuid()];
    }

    public function test_plan_crud_and_subscription_snapshots_preserve_history(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $data = ['name' => 'Pro', 'slug' => 'pro', 'price' => '799.00', 'billing_interval' => 'monthly', 'currency' => 'MXN', 'is_active' => 1];
        $this->post('/admin/plans', $data)->assertSessionHasNoErrors();
        $plan = Plan::where('slug', 'pro')->firstOrFail();
        $this->configurePlan($plan);
        $this->post(route('admin.subscriptions.store', $this->a), ['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => '2026-10-05', 'renews_at' => '2026-11-05'])->assertRedirect()->assertSessionHasNoErrors();
        $current = $this->subscription();
        $this->assertSame('799.00', $current->amount);
        $this->put(route('admin.plans.update', $plan), array_merge($data, ['price' => '999.00', 'billing_interval' => 'yearly']))->assertSessionHasNoErrors();
        $this->assertSame('799.00', $current->fresh()->amount);
        $this->assertSame('monthly', $current->fresh()->billing_interval);
        $this->assertSame(2, $this->a->subscriptions()->count());
        $this->assertSame(1, $this->a->subscriptions()->where('is_current', true)->count());
        $this->post('/admin/plans', $data)->assertSessionHasErrors('slug');
        $this->get('/admin/plans')->assertOk()->assertSee('Pro');
    }

    public function test_active_trial_and_past_due_permit_writes_with_appropriate_notice(): void
    {
        $this->contractSolutions(['smart-links']);
        $this->actingAs($this->client);
        foreach (['active', 'trial', 'past_due'] as $state) {
            $this->subscription()->update(['status' => $state]);
            $this->post(route('admin.smart-links.toggle', $this->ra['smart-links']))->assertRedirect();
            $response = $this->get('/admin/dashboard')->assertOk();
            if ($state === 'past_due') {
                $response->assertSee('Tu renovación está vencida');
            }
        }
    }

    public function test_expired_cancelled_missing_and_inactive_organizations_are_read_only(): void
    {
        $this->contractSolutions(['smart-links']);
        $this->actingAs($this->client);
        foreach (['expired', 'cancelled'] as $state) {
            $this->subscription()->update(['status' => $state, 'ends_at' => now()->subDay()]);
            $this->get('/admin/smart-links')->assertOk()->assertDontSee('/admin/smart-links/create');
            $this->post(route('admin.smart-links.toggle', $this->ra['smart-links']))->assertForbidden();
        }
        $this->subscription()->update(['status' => 'active', 'ends_at' => null]);
        $this->a->update(['is_active' => false]);
        $this->get('/admin/dashboard')->assertOk()->assertSee('Tu negocio está inactivo');
        $this->post(route('admin.smart-links.toggle', $this->ra['smart-links']))->assertForbidden();
        $this->a->update(['is_active' => true]);
        $this->subscription()->update(['is_current' => false]);
        $this->get('/admin/my-subscription')->assertOk()->assertSee('No tienes una suscripción');
        $this->post(route('admin.smart-links.toggle', $this->ra['smart-links']))->assertForbidden();
    }

    public function test_suspension_blocks_operations_but_allows_account_subscription_and_switching(): void
    {
        $this->subscription()->update(['status' => 'suspended']);
        $this->b->users()->attach($this->client, ['role' => 'organization_admin', 'is_active' => true]);
        $this->actingAs($this->client);
        $this->get('/admin/dashboard')->assertForbidden()->assertSee('Tu suscripción está suspendida');
        $this->get('/admin/smart-links')->assertForbidden();
        $this->get('/admin/account')->assertOk();
        $this->get('/admin/my-subscription')->assertOk();
        $this->post('/admin/context', ['organization_id' => $this->b->id])->assertRedirect();
        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_effective_expiry_cancellation_and_seven_day_notice(): void
    {
        $status = app(SubscriptionStatusService::class);
        $this->subscription()->update(['renews_at' => now()->addDays(6)]);
        $this->assertTrue($status->dueSoon($this->a->fresh()));
        $this->subscription()->update(['renews_at' => now()->subMinute()]);
        $this->assertSame('past_due', $status->status($this->a->fresh()));
        $this->subscription()->update(['status' => 'trial']);
        $this->assertSame('expired', $status->status($this->a->fresh()));
        $this->subscription()->update(['status' => 'cancelled', 'ends_at' => now()->addDay()]);
        $this->assertTrue($status->canWrite($this->a->fresh()));
        $this->subscription()->update(['ends_at' => now()->subMinute()]);
        $this->assertFalse($status->canWrite($this->a->fresh()));
        $this->subscription()->update(['status' => 'active', 'starts_at' => now()->addDay(), 'ends_at' => null]);
        $this->assertSame('scheduled', $status->status($this->a->fresh()));
    }

    public function test_partial_payments_balance_idempotency_and_complete_settlement(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin);
        $charge = $this->charge();
        $first = $this->payFields();
        $this->post(route('admin.payments.store', $charge), $first)->assertSessionHasNoErrors();
        $this->post(route('admin.payments.store', $charge), $first)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(5990, $charge->fresh()->balanceCents());
        $this->assertSame('overdue', $charge->fresh()->effectiveStatus());
        $payment = Payment::firstOrFail();
        $this->assertSame($this->a->id, $payment->organization_id);
        $this->assertSame($admin->id, $payment->created_by);
        $this->post(route('admin.payments.store', $charge), $this->payFields(['amount' => '59.90']))->assertSessionHasNoErrors();
        $this->assertSame(0, $charge->fresh()->balanceCents());
        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertSame('active', $this->subscription()->status);
        $this->get('/admin/billing?status=paid')->assertOk()->assertViewHas('charges', fn ($items) => $items->total() === 1);
    }

    public function test_payments_reject_overpayment_invalid_amount_future_date_and_client_access(): void
    {
        $charge = $this->charge();
        $this->actingAs(User::factory()->superAdmin()->create());
        foreach (['100.01', '0', '-1', '0.001'] as $amount) {
            $this->post(route('admin.payments.store', $charge), $this->payFields(['amount' => $amount]))->assertSessionHasErrors('amount');
        }
        $this->post(route('admin.payments.store', $charge), $this->payFields(['paid_at' => '2026-10-06']))->assertSessionHasErrors('paid_at');
        $this->actingAs($this->client);
        $this->post(route('admin.payments.store', $charge), $this->payFields())->assertForbidden();
        $this->post(route('admin.charges.store', $this->a), ['amount' => '50.00', 'due_date' => '2026-10-05', 'concept' => 'No permitido'])->assertForbidden();
        $this->post(route('admin.subscriptions.store', $this->a), [])->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_charge_creation_cancellation_and_subscription_ownership(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $data = ['kind' => 'manual', 'subscription_id' => $this->subscription()->id, 'amount' => '100.00', 'due_date' => '2026-10-05', 'concept' => 'Mensualidad'];
        $this->post(route('admin.charges.store', $this->a), $data)->assertSessionHasNoErrors();
        $charge = Charge::firstOrFail();
        $this->post(route('admin.charges.store', $this->b), $data)->assertNotFound();
        $this->patch(route('admin.charges.cancel', $charge))->assertSessionHasNoErrors();
        $this->assertSame(0, $charge->fresh()->balanceCents());
        $this->post(route('admin.payments.store', $charge), $this->payFields())->assertSessionHasErrors('amount');
        $other = $this->charge();
        $this->post(route('admin.payments.store', $other), $this->payFields())->assertSessionHasNoErrors();
        $this->patch(route('admin.charges.cancel', $other))->assertSessionHasErrors('charge');
    }

    public function test_billing_metrics_and_filters_use_due_dates_payments_and_tenant(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $charge = $this->charge();
        $this->charge(['due_date' => '2026-10-10', 'concept' => 'Próximo']);
        $this->post(route('admin.payments.store', $charge), $this->payFields())->assertSessionHasNoErrors();
        $response = $this->get('/admin/billing')->assertOk();
        $response->assertViewHas('metrics', fn ($m) => $m['income'] === 4010 && $m['balance'] === 15990 && $m['overdue'] === 5990 && $m['upcoming'] === 1);
        $this->get('/admin/billing?status=upcoming')->assertOk()->assertViewHas('charges', fn ($rows) => $rows->total() === 1 && $rows->first()->concept === 'Próximo');
        $this->get('/admin/billing?status=overdue')->assertOk()->assertViewHas('charges', fn ($rows) => $rows->total() === 1);
        $this->get('/admin/billing?organization_id='.$this->b->id)->assertOk()->assertViewHas('charges', fn ($rows) => $rows->total() === 0);
        $this->get('/admin/billing?from=2026-10-06&to=2026-10-20')->assertOk()->assertViewHas('charges', fn ($rows) => $rows->total() === 1)->assertViewHas('payments', fn ($rows) => $rows->total() === 0);
        $this->get('/admin/billing?to=2026-10-05')->assertOk()->assertViewHas('charges', fn ($rows) => $rows->total() === 1);
        $this->get('/admin/clients')->assertOk()->assertSee('Negocio A')->assertSee('Negocio B');
    }

    public function test_public_booking_is_closed_for_expired_contract_without_disclosing_financial_details(): void
    {
        $this->subscription()->update(['status' => 'expired']);
        $this->get('/book/'.$this->a->slug)->assertStatus(503)->assertSee('Temporalmente no disponible')->assertDontSee('SECRETO INTERNO');
        $this->post('/book/'.$this->a->slug, [])->assertStatus(503);
        $this->get('/c/aaa')->assertStatus(503)->assertDontSee('SECRETO INTERNO');
    }

    public function test_booking_rechecks_commercial_access_inside_the_organization_transaction(): void
    {
        $this->assertTrue(app(SubscriptionStatusService::class)->canWrite($this->a));
        $this->subscription()->update(['status' => 'suspended']);
        $before = Appointment::count();
        try {
            app(AppointmentBookingService::class)->book($this->a->id, []);
            $this->fail('A suspended subscription must reject booking inside the lock.');
        } catch (ValidationException $exception) {
            $this->assertSame(['time' => ['Este negocio no recibe reservas actualmente.']], $exception->errors());
        }
        $this->assertSame($before, Appointment::count());
    }
}
