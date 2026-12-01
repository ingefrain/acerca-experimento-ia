<?php
namespace Tests\Feature;

use App\Models\{CommercialServiceLevel, CommercialSolution, LoyaltyCustomer, Organization, Plan, User};
use App\Services\{AgendaStaffCapacity, BillingService, CommercialCatalogInitializer, LoyaltyCommercial};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AgendaBasicCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function packages(): void
    {
        app(CommercialCatalogInitializer::class)->initialize();
        foreach (['basico' => [399, ['appointments' => ['staff_count' => 3], 'loyalty' => ['active_customers' => 500]]],
            'pro' => [799, ['appointments' => ['staff_count' => 10], 'menu' => ['branch_count' => 3, 'menu_views_monthly' => 20000], 'reviews' => [], 'smart-links' => [], 'microsite' => [], 'leads' => []]]] as $slug => [$price, $solutions]) {
            $p = Plan::create(['slug' => $slug, 'name' => $slug, 'price' => $price, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
            foreach ($solutions as $key => $limits) $p->solutions()->create(['commercial_solution_id' => CommercialSolution::where('slug', $key)->value('id'), 'limits' => $limits]);
        }
    }

    public function test_confirmed_update_preserves_pro_historical_contracts_charges_and_payments_and_repeats(): void
    {
        $this->packages();
        $catalog = app(CommercialCatalogInitializer::class); $catalog->initializeOffers();
        foreach (['agenda' => [3, 349], 'agenda-negocio' => [5, 449]] as $slug => [$capacity, $price]) {
            $p = Plan::where('slug', $slug)->first(); $p->update(['price' => $price]); $p->solutions()->sole()->update(['limits' => ['staff_count' => $capacity]]);
            CommercialServiceLevel::whereHas('commercialSolution', fn ($q) => $q->where('slug', 'appointments'))->where('key', $slug === 'agenda' ? 'essential' : 'business')->first()->update(['capacity' => $capacity, 'monthly_price' => $price]);
        }
        $actor = User::factory()->superAdmin()->create(); $this->actingAs($actor);
        $org = Organization::create(['name' => 'Histórico', 'slug' => 'historico']);
        $sub = app(BillingService::class)->subscribe($org, ['plan_id' => Plan::where('slug', 'basico')->value('id'), 'status' => 'active', 'starts_at' => now()->subDay(), 'renews_at' => now()->addMonth()]);
        $charge = app(BillingService::class)->charge($org, ['kind' => 'subscription', 'subscription_id' => $sub->id, 'amount' => 399, 'due_date' => now(), 'concept' => 'Histórico ficticio']);
        app(BillingService::class)->pay($charge, ['amount' => 399, 'paid_at' => now(), 'payment_method' => 'transfer', 'concept' => 'Pago ficticio', 'reference' => 'CANARY-TEST', 'idempotency_key' => 'e24938dc-b338-41f4-a7c1-c7fe1a5a0cc7'], $actor->id);
        $history = []; foreach (['subscriptions', 'subscription_solutions', 'charges', 'payments', 'billing_operations'] as $table) $history[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        $pro = Plan::where('slug', 'pro')->first(); $proBefore = [$pro->toJson(), $pro->solutions()->orderBy('id')->get()->toJson()];
        try { $catalog->initializeOffers(true); $this->fail('Confirmation required'); } catch (\RuntimeException $e) { $this->assertStringContainsString('Capacidad incompatible', $e->getMessage()); }
        $catalog->initializeOffers(true, true);
        $state = DB::table('plan_solutions')->orderBy('id')->get()->toJson(); $catalog->initializeOffers(true, true);
        $this->assertSame($state, DB::table('plan_solutions')->orderBy('id')->get()->toJson());
        foreach ($history as $table => $snapshot) $this->assertSame($snapshot, DB::table($table)->orderBy('id')->get()->toJson());
        $this->assertSame('799.00', $pro->fresh()->price);
        $actualPro = []; foreach ($pro->solutions()->with('commercialSolution')->get() as $row) $actualPro[$row->commercialSolution->slug] = (array) $row->limits;
        $expectedPro = CommercialCatalogInitializer::PRO_SOLUTIONS; ksort($actualPro); ksort($expectedPro);
        $this->assertSame($expectedPro, $actualPro);
        foreach (['agenda' => [1, '249.00'], 'agenda-negocio' => [3, '349.00'], 'agenda-superior' => [10, '599.00']] as $slug => [$capacity, $price]) {
            $plan = Plan::where('slug', $slug)->first(); $this->assertSame($price, $plan->price); $this->assertSame($capacity, $plan->solutions()->sole()->limits->staff_count);
        }
        $this->assertDatabaseCount('plans', 14); $this->assertDatabaseCount('commercial_service_levels', 12);
        $basic = Plan::where('slug', 'basico')->first(); $this->assertSame('399.00', $basic->price);
        $actual = []; foreach ($basic->solutions()->with('commercialSolution')->get() as $row) $actual[$row->commercialSolution->slug] = (array) $row->limits;
        $expected = CommercialCatalogInitializer::BASIC_SOLUTIONS; ksort($actual); ksort($expected); $this->assertSame($expected, $actual);
        $this->assertSame(3, $sub->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'appointments'))->first()->limits->staff_count);
    }

    public function test_new_basic_has_five_modules_excludes_menu_and_enforces_both_capacities(): void
    {
        $this->packages(); app(CommercialCatalogInitializer::class)->initializeOffers(true, true);
        $user = User::factory()->create(); $org = Organization::create(['name' => 'Nuevo Básico', 'slug' => 'nuevo-basico']); $org->users()->attach($user, ['role' => 'organization_admin', 'is_active' => true]);
        app(BillingService::class)->subscribe($org, ['plan_id' => Plan::where('slug', 'basico')->value('id'), 'status' => 'active', 'starts_at' => now()->subDay(), 'renews_at' => now()->addMonth()]); $this->actingAs($user);
        foreach (['admin.appointments.index', 'admin.loyalty.index', 'admin.smart-links.index', 'admin.microsites.index', 'admin.leads.index'] as $route) $this->get(route($route))->assertOk();
        $this->get(route('admin.menus.index'))->assertForbidden();
        $fields = ['organization_id' => $org->id, 'name' => 'Profesional', 'is_active' => 1, 'assigned_ids' => []];
        $this->post(route('admin.staff.store'), $fields)->assertSessionHasNoErrors(); $this->post(route('admin.staff.store'), $fields)->assertSessionHasErrors('is_active');
        $this->assertSame(1, app(AgendaStaffCapacity::class)->summary($org)['capacity']);
        $this->assertSame(500, app(LoyaltyCommercial::class)->profile($org)['capacity']);
        $rows = []; for ($i = 0; $i < 499; $i++) $rows[] = ['organization_id' => $org->id, 'name' => 'Ficticio '.$i, 'phone_normalized' => '000000'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()];
        DB::table('loyalty_customers')->insert($rows);
        app(LoyaltyCommercial::class)->register($org, 'Lugar 500', '0000000998'); $this->assertSame(500, LoyaltyCustomer::where('organization_id', $org->id)->count());
        try { app(LoyaltyCommercial::class)->register($org, 'Lugar 501', '0000000999'); $this->fail('Capacity exceeded'); } catch (\Illuminate\Validation\ValidationException $e) { $this->assertArrayHasKey('capacity', $e->errors()); }
    }
    public function test_legacy_named_offer_is_reused_and_missing_basic_is_created_once(): void
    {
        $this->packages(); Plan::where('slug', 'basico')->first()->delete();
        $agenda = CommercialSolution::where('slug', 'appointments')->first();
        $plan = Plan::create(['slug' => 'agenda-esencial', 'name' => 'Agenda Esencial', 'price' => 349, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $plan->solutions()->create(['commercial_solution_id' => $agenda->id, 'limits' => ['staff_count' => 3]]);
        $catalog = app(CommercialCatalogInitializer::class); $offers = $catalog->initializeOffers(true, true);
        $this->assertSame($plan->id, $offers['agenda']->id); $this->assertDatabaseMissing('plans', ['slug' => 'agenda']);
        $id = Plan::where('slug', 'basico')->value('id'); $catalog->initializeOffers(true, true);
        $this->assertSame($id, Plan::where('slug', 'basico')->value('id')); $this->assertDatabaseCount('plans', 14);
        $this->assertSame(6, Plan::find($id)->solutions()->count());
    }

}
