<?php

namespace Tests\Feature;

use App\Models\{BillingOperation, CommercialSolution, Organization, Plan, User};
use App\Services\{BillingService, CommercialCapabilities, CommercialCatalogInitializer, FreeTrial};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class TrialLaunchCatalogTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function catalogue(): array
    {
        foreach (CommercialCapabilities::CATALOG as $slug => $fields) {
            CommercialSolution::firstOrCreate(['slug' => $slug], $fields);
        }
        $plans = [];
        foreach (['basico' => [399, ['appointments' => ['staff_count' => 3], 'loyalty' => ['active_customers' => 500]]],
            'agenda-max' => [999, ['appointments' => ['staff_count' => null]]],
            'pro' => [799, ['appointments' => ['staff_count' => 10], 'menu' => ['menu_views_monthly' => 20000]]],
            'experimental' => [777, ['smart-links' => []]]] as $slug => [$price, $solutions]) {
            $plan = Plan::create(['slug' => $slug, 'name' => $slug, 'price' => $price,
                'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
            foreach ($solutions as $key => $limits) {
                $plan->solutions()->create(['commercial_solution_id' => CommercialSolution::where('slug', $key)->value('id'), 'limits' => $limits]);
            }
            $plans[$slug] = $plan;
        }
        return $plans;
    }

    private function snapshots(array $tables): array
    {
        $snapshots = [];
        foreach ($tables as $table) $snapshots[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        return $snapshots;
    }

    public function test_scoped_closing_is_repeatable_and_preserves_contracts_payments_and_provider_orders(): void
    {
        $plans = $this->catalogue();
        $actor = User::factory()->superAdmin()->create(); $this->actingAs($actor);
        foreach (['basico', 'agenda-max'] as $slug) {
            $org = Organization::create(['name' => 'Histórico '.$slug, 'slug' => 'historico-'.$slug]);
            $sub = app(BillingService::class)->subscribe($org, ['plan_id' => $plans[$slug]->id,
                'status' => 'active', 'starts_at' => now()->subDay(), 'renews_at' => now()->addMonth()]);
            $charge = app(BillingService::class)->charge($org, ['subscription_id' => $sub->id, 'kind' => 'subscription',
                'amount' => $sub->amount, 'due_date' => now(), 'concept' => 'Histórico ficticio']);
            BillingOperation::create(['id' => (string) Str::uuid(), 'organization_id' => $org->id, 'charge_id' => $charge->id,
                'provider' => 'mercadopago', 'provider_environment' => 'sandbox', 'kind' => 'create_checkout', 'status' => 'completed',
                'idempotency_key' => hash('sha256', $slug), 'provider_resource_id' => 'ORD_FICTITIOUS_'.$slug,
                'request_data' => ['amount_cents' => (int) $sub->amount * 100, 'currency' => 'MXN']]);
            app(BillingService::class)->pay($charge, ['amount' => $sub->amount, 'paid_at' => now(), 'payment_method' => 'transfer',
                'concept' => 'Pago ficticio', 'idempotency_key' => (string) \Illuminate\Support\Str::uuid()], $actor->id);
        }
        $tables = ['subscriptions', 'subscription_solutions', 'charges', 'payments', 'billing_operations'];
        $history = $this->snapshots($tables);
        $others = [$plans['pro']->fresh()->toJson(), $plans['experimental']->fresh()->toJson(), $this->plan->fresh()->toJson()];
        $catalog = app(CommercialCatalogInitializer::class);
        $result = $catalog->initializeTrialLaunchOffers(true);
        $this->assertSame($history, $this->snapshots($tables));
        $this->assertSame($others, [$plans['pro']->fresh()->toJson(), $plans['experimental']->fresh()->toJson(), $this->plan->fresh()->toJson()]);
        $this->assertSame('399.00', $result['basic']->price);
        $actual = [];
        foreach ($result['basic']->solutions()->with('commercialSolution')->get() as $row) $actual[$row->commercialSolution->slug] = (array) $row->limits;
        ksort($actual); $expected = CommercialCatalogInitializer::BASIC_SOLUTIONS; ksort($expected);
        $this->assertSame($expected, $actual); $this->assertCount(6, $actual); $this->assertArrayNotHasKey('menu', $actual);
        $this->assertFalse($result['retired']->is_active); $this->assertSame('999.00', $result['retired']->price);
        $this->assertSame('0.00', $result['trial']->price);
        $state = $this->snapshots(['plans', 'plan_solutions']);
        $catalog->initializeTrialLaunchOffers(true);
        $this->assertSame($state, $this->snapshots(['plans', 'plan_solutions']));
        $this->assertSame($history, $this->snapshots($tables));
    }

    public function test_retired_max_cannot_be_selected_in_trial_or_new_internal_contract(): void
    {
        $plans = $this->catalogue(); app(CommercialCatalogInitializer::class)->initializeTrialLaunchOffers(true);
        $this->a->subscriptions()->delete(); \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $this->actingAs($this->client)->get(route('admin.subscription'))->assertOk()->assertDontSee('agenda-max')->assertSee('basico');
        $this->post(route('admin.trial.select'), ['plan_id' => $plans['agenda-max']->id])->assertNotFound();
        $this->assertDatabaseCount('charges', 0);
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->post(route('admin.subscriptions.store', $this->b), ['plan_id' => $plans['agenda-max']->id,
            'status' => 'active', 'starts_at' => now()->toDateString(), 'renews_at' => now()->addMonth()->toDateString()])
            ->assertSessionHasErrors('plan_id');
    }

    public function test_confirmation_and_atomic_rollback_protect_existing_catalogue(): void
    {
        $this->catalogue(); $catalog = app(CommercialCatalogInitializer::class);
        $before = $this->snapshots(['plans', 'plan_solutions']);
        try { $catalog->initializeTrialLaunchOffers(); $this->fail('Confirmation required'); }
        catch (\RuntimeException $error) { $this->assertStringContainsString('Confirma', $error->getMessage()); }
        $this->assertSame($before, $this->snapshots(['plans', 'plan_solutions']));
        CommercialSolution::where('slug', 'reviews')->update(['is_active' => false]);
        try { $catalog->initializeTrialLaunchOffers(true); $this->fail('Missing active solution must reject'); }
        catch (\Illuminate\Validation\ValidationException $error) { $this->assertNotEmpty($error->getMessage()); }
        $this->assertSame($before, $this->snapshots(['plans', 'plan_solutions']));
    }

    public function test_new_basic_has_five_accessible_modules_and_enforces_one_professional(): void
    {
        $this->catalogue(); $result = app(CommercialCatalogInitializer::class)->initializeTrialLaunchOffers(true);
        $org = Organization::create(['name' => 'Nuevo Básico ficticio', 'slug' => 'new-basic-test']);
        $org->users()->attach($this->client, ['role' => 'organization_admin', 'is_active' => true]);
        app(BillingService::class)->subscribe($org, ['plan_id' => $result['basic']->id, 'status' => 'active',
            'starts_at' => now()->subDay(), 'renews_at' => now()->addMonth()]);
        $this->actingAs($this->client)->withSession(['organization_id' => $org->id]);
        foreach (['appointments', 'loyalty', 'smart-links', 'microsites', 'leads'] as $module) {
            $this->get(route('admin.'.$module.'.index'))->assertOk();
        }
        $this->get(route('admin.menus.index'))->assertForbidden();
        $fields = ['organization_id' => $org->id, 'name' => 'Ficticio', 'is_active' => 1, 'assigned_ids' => []];
        $this->post(route('admin.staff.store'), $fields)->assertSessionHasNoErrors();
        $this->post(route('admin.staff.store'), $fields)->assertSessionHasErrors('is_active');
        $this->assertSame(1, app(\App\Services\AgendaStaffCapacity::class)->summary($org)['capacity']);
        $this->assertSame(500, app(\App\Services\LoyaltyCommercial::class)->profile($org)['capacity']);
    }
}
