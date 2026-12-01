<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\CommercialSolution;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\BillingService;
use App\Services\CommercialCapabilities;
use App\Services\LoyaltyCommercial;
use App\Services\LoyaltyOperations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\VisualPageExporter;
use Tests\TestCase;

class LoyaltyCommercialTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;

    private Organization $b;

    private Subscription $subscription;

    private User $user;

    private LoyaltyCommercial $commercial;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 10)->startOfDay());
        $this->a = Organization::create(['name' => 'Empresa ficticia A', 'slug' => 'commercial-a']);
        $this->b = Organization::create(['name' => 'Empresa ficticia B', 'slug' => 'commercial-b']);
        $plan = Plan::create(['name' => 'Contrato combinado', 'slug' => 'commercial', 'price' => 299, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        $solution = CommercialSolution::create(['slug' => 'loyalty'] + CommercialCapabilities::CATALOG['loyalty']);
        foreach ([$this->a, $this->b] as $organization) {
            $subscription = $organization->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now()->subDays(10),
                'renews_at' => now()->addDays(20), 'amount' => 299, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'billing_mode' => 'manual', 'commercial_terms_confirmed_at' => now()]);
            $subscription->forceFill(['commercial_terms_confirmed_at' => now()])->save();
            $subscription->solutions()->create(['commercial_solution_id' => $solution->id, 'solution_name_snapshot' => $solution->name, 'limits' => ['active_customers' => 500]]);
        }
        $this->subscription = $this->a->currentSubscription()->firstOrFail();
        $this->user = User::factory()->create();
        $this->a->users()->attach($this->user, ['role' => 'organization_admin', 'is_active' => true]);
        $this->actingAs($this->user);
        $this->commercial = app(LoyaltyCommercial::class);
    }

    private function consumers(int $count): void
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $rows[] = ['organization_id' => $this->a->id, 'name' => 'Ficticio '.$i, 'phone_normalized' => '000'.str_pad((string) $i, 7, '0', STR_PAD_LEFT), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('loyalty_customers')->insert($rows);
    }

    private function charge(string $amount): Charge
    {
        return app(BillingService::class)->charge($this->a, ['kind' => 'subscription', 'subscription_id' => $this->subscription->id, 'amount' => $amount, 'due_date' => now(), 'concept' => 'Cuota ficticia']);
    }

    private function reject(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Expected validation rejection: '.$field);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    public function test_differences_preserve_included_capacity_and_base_price(): void
    {
        $this->assertSame(0, $this->commercial->surchargeCents($this->subscription, 'essential'));
        $this->assertSame(5000, $this->commercial->surchargeCents($this->subscription, 'business'));
        $this->assertSame(15000, $this->commercial->surchargeCents($this->subscription, 'unlimited'));
        $renewal = $this->subscription->renews_at;
        $this->post('/admin/loyalty/capacity', ['tier' => 'business', 'confirmed' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('299.00', $this->subscription->fresh()->amount);
        $this->assertEquals($renewal, $this->subscription->fresh()->renews_at);
        $this->assertSame(['active_customers' => 500], (array) $this->commercial->solution($this->subscription)->limits);
        $this->assertSame(1000, $this->commercial->profile($this->a)['capacity']);
        $this->assertSame(0, Charge::count());
        $businessIncluded = $this->b->currentSubscription()->firstOrFail();
        $this->commercial->solution($businessIncluded)->update(['limits' => ['active_customers' => 1000]]);
        $this->assertSame(0, $this->commercial->surchargeCents($businessIncluded, 'essential'));
        $this->assertSame(10000, $this->commercial->surchargeCents($businessIncluded, 'unlimited'));
    }

    public function test_old_pending_charge_can_be_paid_after_upgrade_and_new_charge_freezes_supplement(): void
    {
        $old = $this->charge('299.00');
        $this->commercial->changeTier($this->a, 'business');
        $new = $this->charge('349.00');
        $this->assertSame('299.00', $old->fresh()->amount);
        $this->assertSame('0.00', $old->fresh()->loyalty_surcharge_snapshot);
        $this->assertSame('50.00', $new->loyalty_surcharge_snapshot);
        $this->reject(fn () => $this->charge('299.00'), 'amount');
        foreach ([$old, $new] as $charge) {
            app(BillingService::class)->pay($charge, ['amount' => $charge->amount, 'paid_at' => now(), 'payment_method' => 'transfer', 'concept' => 'Pago ficticio', 'idempotency_key' => (string) Str::uuid()], $this->user->id);
            $this->assertSame('paid', $charge->fresh()->status);
            $this->assertNotNull($charge->fresh()->period_start);
            $this->assertNotNull($charge->fresh()->period_end);
        }
        $this->assertEquals($new->fresh()->period_end, $this->subscription->fresh()->paid_through);
        $this->assertSame('299.00', $old->fresh()->amount);
        $this->assertSame('299.00', $this->subscription->fresh()->amount);
    }

    public function test_charge_snapshot_is_immutable_and_tampered_amount_is_rejected(): void
    {
        $this->commercial->changeTier($this->a, 'business');
        $charge = $this->charge('349.00');
        $this->reject(fn () => $charge->update(['loyalty_surcharge_snapshot' => 0]), 'charge');
        $charge->refresh();
        $charge->update(['amount' => 299]);
        $this->reject(fn () => app(BillingService::class)->pay($charge, ['amount' => 299, 'paid_at' => now(), 'payment_method' => 'transfer', 'concept' => 'Inválido', 'idempotency_key' => (string) Str::uuid()], $this->user->id), 'charge');
        $this->assertNull($charge->fresh()->period_start);
    }

    public function test_only_one_change_per_actual_period_and_repeat_submission_is_safe(): void
    {
        $start = now()->subDays(10);
        $this->subscription->charges()->create(['organization_id' => $this->a->id, 'kind' => 'subscription', 'amount' => 299, 'currency' => 'MXN', 'due_date' => now(), 'concept' => 'Vigente', 'status' => 'paid', 'period_start' => $start, 'period_end' => now()->addDays(20)]);
        $this->commercial->changeTier($this->a, 'business');
        $this->commercial->changeTier($this->a, 'business');
        $this->reject(fn () => $this->commercial->changeTier($this->a, 'unlimited'), 'tier');
        $future = now()->addDays(20);
        $this->subscription->charges()->create(['organization_id' => $this->a->id, 'kind' => 'subscription', 'amount' => 349, 'loyalty_surcharge_snapshot' => 50, 'currency' => 'MXN', 'due_date' => now(), 'concept' => 'Anticipado', 'status' => 'paid', 'period_start' => $future, 'period_end' => $future->copy()->addMonth()]);
        $this->assertEquals($start, $this->commercial->currentPeriodStart($this->subscription));
        $this->reject(fn () => $this->commercial->changeTier($this->a, 'unlimited'), 'tier');
        $this->travelTo($future->copy()->addSecond());
        $this->subscription->update(['paid_through' => $future->copy()->addMonth(), 'renews_at' => $future->copy()->addMonth()]);
        $this->commercial->changeTier($this->a, 'unlimited');
        $this->assertSame('unlimited', $this->commercial->solution($this->subscription)->loyalty_tier);
    }

    public function test_upgrade_then_next_period_downgrade_preserves_other_modules_and_charge_history(): void
    {
        $solution = CommercialSolution::create(['slug' => 'smart-links'] + CommercialCapabilities::CATALOG['smart-links']);
        $this->subscription->solutions()->create(['commercial_solution_id' => $solution->id, 'solution_name_snapshot' => $solution->name, 'limits' => []]);
        $old = $this->charge('299.00');
        $this->post('/admin/loyalty/capacity', ['tier' => 'business', 'confirmed' => 1])->assertSessionHasNoErrors();
        $upgraded = $this->charge('349.00');
        $this->post('/admin/loyalty/capacity', ['tier' => 'essential', 'confirmed' => 1])->assertSessionHasErrors('tier');
        $nextStart = now()->addDays(20);
        $this->subscription->charges()->create(['organization_id' => $this->a->id, 'kind' => 'subscription', 'amount' => 349,
            'loyalty_surcharge_snapshot' => 50, 'currency' => 'MXN', 'due_date' => $nextStart, 'concept' => 'Periodo ficticio siguiente',
            'status' => 'paid', 'period_start' => $nextStart, 'period_end' => $nextStart->copy()->addMonth()]);
        $this->travelTo($nextStart->copy()->addSecond());
        $this->subscription->update(['paid_through' => $nextStart->copy()->addMonth(), 'renews_at' => $nextStart->copy()->addMonth()]);
        $this->post('/admin/loyalty/capacity', ['tier' => 'essential', 'confirmed' => 1])->assertSessionHasNoErrors();
        $reduced = $this->charge('299.00');
        $this->assertSame('299.00', $old->fresh()->amount);
        $this->assertSame('349.00', $upgraded->fresh()->amount);
        $this->assertSame('50.00', $upgraded->fresh()->loyalty_surcharge_snapshot);
        $this->assertSame('299.00', $reduced->amount);
        $this->assertSame('0.00', $reduced->loyalty_surcharge_snapshot);
        $this->assertSame(500, $this->commercial->profile($this->a)['capacity']);
        $this->assertSame(2, $this->subscription->solutions()->count());
        $this->get('/admin/smart-links')->assertOk();
    }

    public function test_grace_keeps_period_rule_and_renewal_date(): void
    {
        $end = now()->subDays(2);
        $start = $end->copy()->subMonth();
        $this->subscription->update(['renews_at' => $end, 'paid_through' => $end, 'grace_ends_at' => $end->copy()->addDays(config('acerca.billing_grace_days'))]);
        $this->subscription->charges()->create(['organization_id' => $this->a->id, 'kind' => 'subscription', 'amount' => 299, 'currency' => 'MXN', 'due_date' => $start, 'concept' => 'Periodo en gracia', 'status' => 'paid', 'period_start' => $start, 'period_end' => $end]);
        $this->commercial->changeTier($this->a, 'business');
        $this->assertEquals($start, $this->commercial->solution($this->subscription)->loyalty_changed_period_start);
        $this->assertEquals($end, $this->subscription->fresh()->renews_at);
        $this->reject(fn () => $this->commercial->changeTier($this->a, 'essential'), 'tier');
    }

    public function test_capacity_blocks_new_consumers_but_not_existing_operations_or_other_organizations(): void
    {
        $this->consumers(500);
        $this->reject(fn () => $this->commercial->register($this->a, 'Nuevo', '0000000900'), 'capacity');
        $existing = $this->commercial->register($this->a, 'Duplicado', '+52 000 000 0000');
        $this->assertSame('Ficticio 0', $existing->name);
        $other = $this->commercial->register($this->b, 'Otra empresa', '0000000000');
        $this->assertSame($this->b->id, $other->organization_id);
        LoyaltyProgram::create(['organization_id' => $this->a->id, 'visits_required' => 10]);
        $visit = app(LoyaltyOperations::class)->visit($this->a->id, $existing->id, $this->user->id, (string) Str::uuid());
        $this->assertSame(1, $visit->position);
        $this->assertSame(0, $this->commercial->profile($this->a)['available']);
    }

    public function test_downgrade_rejects_excess_active_consumers(): void
    {
        $solution = $this->commercial->solution($this->subscription);
        $solution->update(['loyalty_tier' => 'business']);
        $this->consumers(501);
        $this->reject(fn () => $this->commercial->changeTier($this->a, 'essential'), 'tier');
        $this->commercial->setActive($this->a, [LoyaltyCustomer::first()->id], false);
        $this->commercial->changeTier($this->a, 'essential');
        $this->assertSame(500, $this->commercial->profile($this->a)['active']);
    }

    public function test_deactivation_keeps_history_and_phone_and_reactivation_checks_capacity(): void
    {
        $customer = $this->commercial->register($this->a, 'Ficticio', '0000000999');
        $program = LoyaltyProgram::create(['organization_id' => $this->a->id, 'visits_required' => 1]);
        $program->milestones()->create(['organization_id' => $this->a->id, 'position' => 1, 'description' => 'Recompensa ficticia']);
        $operations = app(LoyaltyOperations::class);
        $visit = $operations->visit($this->a->id, $customer->id, $this->user->id, (string) Str::uuid());
        $reward = $visit->reward;
        $redemption = $reward->only(['redeemed_at', 'redeemed_by', 'redemption_idempotency_key']);
        $this->commercial->setActive($this->a, [$customer->id], false);
        $this->assertSame($customer->id, $this->commercial->register($this->a, 'Duplicado', '+52 000 000 0999')->id);
        $this->reject(fn () => $operations->visit($this->a->id, $customer->id, $this->user->id, (string) Str::uuid()), 'customer');
        $this->reject(fn () => $operations->redeem($this->a->id, $customer->id, $reward->id, $this->user->id, (string) Str::uuid()), 'customer');
        $this->assertNotNull($visit->fresh());
        $this->assertNotNull($reward->fresh()->redeemed_at);
        $this->assertEquals($redemption, $reward->fresh()->only(['redeemed_at', 'redeemed_by', 'redemption_idempotency_key']));
        $this->consumers(500);
        $this->reject(fn () => $this->commercial->setActive($this->a, [$customer->id], true), 'capacity');
        $this->commercial->setActive($this->a, [LoyaltyCustomer::where('is_active', true)->first()->id], false);
        $this->commercial->setActive($this->a, [$customer->id], true);
        $this->assertTrue($customer->fresh()->is_active);
        $this->assertSame(1, $customer->cards()->count());
    }

    public function test_cleanup_filters_oldest_first_and_warns_about_pending_rewards(): void
    {
        $old = $this->commercial->register($this->a, 'Antiguo ficticio', '0000000900');
        $old->forceFill(['created_at' => now()->subDays(400)])->save();
        $recent = $this->commercial->register($this->a, 'Reciente ficticio', '0000000901');
        $this->commercial->register($this->b, 'Privado otra empresa', '0000000900');
        foreach (['none', '90', '180', '365'] as $filter) {
            $response = $this->get('/admin/loyalty/cleanup?activity='.$filter)->assertOk()->assertSee('Antiguo ficticio')->assertDontSee('Privado otra empresa');
            if ($filter === 'none') {
                $response->assertSeeInOrder(['Antiguo ficticio', 'Reciente ficticio']);
            } else {
                $response->assertDontSee('Reciente ficticio');
            }
        }
        $program = LoyaltyProgram::create(['organization_id' => $this->a->id, 'visits_required' => 1]);
        $program->milestones()->create(['organization_id' => $this->a->id, 'position' => 1, 'description' => 'Ficticia']);
        $visit = app(LoyaltyOperations::class)->visit($this->a->id, $old->id, $this->user->id, (string) Str::uuid());
        $visit->update(['visited_at' => now()->subDays(200)]);
        $this->get('/admin/loyalty/cleanup?activity=180')->assertOk()->assertSee('recompensa')->assertSee('Antiguo ficticio');
        $this->get('/admin/loyalty/cleanup?activity=365')->assertOk()->assertDontSee('Antiguo ficticio');
        $this->post('/admin/loyalty/customers/state', ['customer_ids' => [$old->id, $recent->id], 'is_active' => 0, 'confirmed' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(0, LoyaltyCustomer::where('organization_id', $this->a->id)->where('is_active', true)->count());
        $this->assertNull($visit->fresh()->voided_at);
    }

    public function test_state_permissions_confirmation_and_tenant_boundary_are_enforced(): void
    {
        $customer = $this->commercial->register($this->b, 'Privado', '0000000999');
        $this->post('/admin/loyalty/customers/state', ['customer_ids' => [$customer->id], 'is_active' => 0, 'confirmed' => 1])->assertNotFound();
        $this->assertTrue($customer->fresh()->is_active);
        $own = $this->commercial->register($this->a, 'Propio', '0000000999');
        $this->post('/admin/loyalty/customers/state', ['customer_ids' => [$own->id], 'is_active' => 0])->assertSessionHasErrors('confirmed');
        $this->post('/admin/loyalty/capacity', ['tier' => 'business'])->assertSessionHasErrors('confirmed');
        $this->a->users()->updateExistingPivot($this->user, ['role' => 'organization_editor']);
        $this->get('/admin/loyalty/cleanup')->assertForbidden();
        $this->post('/admin/loyalty/customers/state', ['customer_ids' => [$own->id], 'is_active' => 0, 'confirmed' => 1])->assertForbidden();
        $this->post('/admin/loyalty/capacity', ['tier' => 'business', 'confirmed' => 1])->assertForbidden();
    }

    public function test_undefined_legacy_capacity_requires_explicit_internal_assignment(): void
    {
        $solution = $this->commercial->solution($this->subscription);
        $solution->update(['limits' => []]);
        $this->assertNull($this->commercial->profile($this->a)['tier']);
        $this->reject(fn () => $this->commercial->register($this->a, 'Nuevo', '0000000999'), 'capacity');
        $this->post('/admin/loyalty/capacity/initialize', ['tier' => 'essential', 'confirmed' => 1])->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->post('/admin/loyalty/capacity/initialize?organization_id='.$this->a->id, ['tier' => 'essential', 'confirmed' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('essential', $this->commercial->solution($this->subscription)->loyalty_tier);
        $this->assertNotNull($this->commercial->solution($this->subscription)->loyalty_initialized_by);
        $this->assertSame('299.00', $this->subscription->fresh()->amount);
        $this->reject(fn () => $this->commercial->initialize($this->a, 'unlimited', $this->user->id), 'tier');
    }

    public function test_capacity_alerts_and_mobile_views_render(): void
    {
        $this->consumers(400);
        $this->get('/admin/loyalty')->assertOk()->assertSee('80%');
        DB::table('loyalty_customers')->where('organization_id', $this->a->id)->delete();
        $this->consumers(450);
        $this->get('/admin/loyalty')->assertOk()->assertSee('90%');
        DB::table('loyalty_customers')->where('organization_id', $this->a->id)->delete();
        $this->consumers(500);
        $this->get('/admin/loyalty')->assertOk()->assertSee('100%');
        DB::table('loyalty_customers')->where('organization_id', $this->a->id)->update(['is_active' => false]);
        $this->get('/admin/loyalty/capacity')->assertOk()->assertSee('Esencial')->assertSee('Negocio')->assertSee('Ilimitado')->assertSee('349.00')->assertSee('449.00');
        if ($directory = getenv('LOYALTY_PREVIEW_DIRECTORY')) {
            DB::table('loyalty_customers')->whereIn('phone_normalized', ['0000000000', '0000000001'])->update(['is_active' => true, 'created_at' => now()->subDays(400)]);
            foreach (['capacity' => '/admin/loyalty/capacity', 'cleanup' => '/admin/loyalty/cleanup?activity=180', 'customers' => '/admin/loyalty'] as $name => $path) {
                $html = VisualPageExporter::render($this->get($path)->assertOk()->getContent(), []);
                file_put_contents($directory.'/'.$name.'.html', str_replace('/assets/', 'http://localhost/acerca/site/public/assets/', $html));
            }
        }
    }

    public function test_explicit_unlimited_and_included_business_use_the_correct_prices(): void
    {
        $solution = $this->commercial->solution($this->subscription);
        $solution->update(['limits' => ['active_customers' => 1000]]);
        $this->assertSame('business', $this->commercial->profile($this->a)['tier']);
        $this->assertSame(29900, $this->commercial->monthlyCents($this->subscription, 'essential'));
        $this->assertSame(39900, $this->commercial->monthlyCents($this->subscription, 'unlimited'));
        $solution->update(['limits' => ['active_customers' => null]]);
        $this->consumers(1001);
        $this->commercial->register($this->a, 'Sin límite ficticio', '0000009999');
        $profile = $this->commercial->profile($this->a);
        $this->assertSame('unlimited', $profile['tier']);
        $this->assertSame(1002, $profile['active']);
        $this->assertNull($profile['capacity']);
        $this->assertNull($profile['percent']);
        $this->assertSame(0, $this->commercial->surchargeCents($this->subscription, 'business'));
    }

    public function test_bulk_cross_tenant_request_is_atomic_and_legacy_operations_are_preserved(): void
    {
        $own = $this->commercial->register($this->a, 'Propio', '0000009999');
        $foreign = $this->commercial->register($this->b, 'Ajeno', '0000009999');
        $this->post('/admin/loyalty/customers/state', ['customer_ids' => [$own->id, $foreign->id], 'is_active' => 0, 'confirmed' => 1])->assertNotFound();
        $this->assertTrue($own->fresh()->is_active);
        $this->commercial->solution($this->subscription)->update(['limits' => []]);
        LoyaltyProgram::create(['organization_id' => $this->a->id, 'visits_required' => 10]);
        $visit = app(LoyaltyOperations::class)->visit($this->a->id, $own->id, $this->user->id, (string) Str::uuid());
        $this->assertSame(1, $visit->position);
        $this->post('/admin/loyalty/capacity?organization_id='.$this->b->id, ['tier' => 'business', 'confirmed' => 1])->assertForbidden();
        $this->assertSame(0, DB::table('subscription_solutions')->join('subscriptions', 'subscriptions.id', '=', 'subscription_solutions.subscription_id')->where('subscriptions.organization_id', $this->b->id)->whereNotNull('loyalty_tier')->count());
    }
}
