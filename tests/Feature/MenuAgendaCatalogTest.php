<?php

namespace Tests\Feature;

use App\Models\CommercialServiceLevel;
use App\Models\CommercialSolution;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\BillingService;
use App\Services\CommercialCatalogInitializer;
use App\Services\CommercialTerms;
use Database\Seeders\LoyaltyCommercialCatalogSeeder;
use Database\Seeders\SaasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MenuAgendaCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        app(CommercialCatalogInitializer::class)->initialize();
        $this->seed(LoyaltyCommercialCatalogSeeder::class);
    }

    private function packages(): array
    {
        $agenda = CommercialSolution::where('slug', 'appointments')->firstOrFail();
        $menu = CommercialSolution::where('slug', 'menu')->firstOrFail();
        $plans = [];
        foreach (['basico' => [399, ['staff_count' => 500]], 'pro' => [799, ['staff_count' => 10]]] as $slug => [$price, $limits]) {
            $plan = Plan::create(['slug' => $slug, 'name' => $slug, 'price' => $price, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
            $plan->solutions()->create(['commercial_solution_id' => $agenda->id, 'limits' => $limits]);
            $plan->solutions()->create(['commercial_solution_id' => $menu->id, 'limits' => ['menu_views_monthly' => 1000, 'branch_count' => 1]]);
            $plans[$slug] = $plan;
        }
        return $plans;
    }

    public function test_exact_levels_individual_offers_and_idempotence_preserve_loyalty(): void
    {
        $loyalty = CommercialServiceLevel::orderBy('id')->get()->toJson();
        $catalog = app(CommercialCatalogInitializer::class);
        $catalog->initializeOffers();
        $before = DB::table('plans')->orderBy('id')->get()->toJson();
        $catalog->initializeOffers();
        $this->assertSame($before, DB::table('plans')->orderBy('id')->get()->toJson());
        $this->assertSame($loyalty, CommercialServiceLevel::whereHas('commercialSolution', fn ($q) => $q->where('slug', 'loyalty'))->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('commercial_service_levels', 12);
        $this->assertDatabaseCount('plans', 12);
        foreach (CommercialCatalogInitializer::OFFERS as $slug => $offer) {
            $this->assertDatabaseHas('commercial_service_levels', ['commercial_solution_id' => CommercialSolution::where('slug', $offer['solution'])->value('id'),
                'key' => $offer['key'], 'metric' => $offer['metric'], 'capacity' => $offer['capacity'], 'monthly_price' => $offer['price']]);
            $plan = Plan::where('slug', $slug)->firstOrFail();
            $this->assertSame(number_format($offer['price'], 2, '.', ''), $plan->price);
            $this->assertSame($offer['capacity'], ((array) $plan->solutions()->sole()->limits)[$offer['metric']]);
        }
        $this->assertDatabaseCount('subscriptions', 0);
        Http::assertNothingSent();
    }

    public function test_existing_plan_and_level_prices_are_not_synchronized_or_reset(): void
    {
        $catalog = app(CommercialCatalogInitializer::class);
        $catalog->initializeOffers();
        Plan::where('slug', 'menu-negocio')->first()->update(['price' => 239, 'is_active' => false]);
        CommercialServiceLevel::whereHas('commercialSolution', fn ($q) => $q->where('slug', 'menu'))->where('key', 'business')->first()->update(['monthly_price' => 249, 'is_active' => false]);
        try { $catalog->initializeOffers(); $this->fail('Expected price discrepancy'); }
        catch (\RuntimeException $error) { $this->assertStringContainsString('Precio diferente', $error->getMessage()); }
        $this->assertDatabaseHas('plans', ['slug' => 'menu-negocio', 'price' => 239, 'is_active' => false]);
        $this->assertDatabaseHas('commercial_service_levels', ['key' => 'business', 'metric' => 'menu_views_monthly', 'monthly_price' => 249, 'is_active' => false]);
    }

    public function test_package_corrections_only_affect_new_contracts_and_keep_old_charges(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $plans = $this->packages();
        $old = [];
        foreach ($plans as $key => $plan) {
            $org = Organization::create(['name' => $key, 'slug' => 'old-'.$key]);
            $sub = app(BillingService::class)->subscribe($org, ['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now(), 'renews_at' => now()->addMonth()]);
            app(BillingService::class)->charge($org, ['kind' => 'subscription', 'subscription_id' => $sub->id, 'amount' => $sub->amount, 'due_date' => now(), 'concept' => 'Orden histórica']);
            $old[$key] = $sub;
        }
        $history = [];
        foreach (['subscriptions', 'subscription_solutions', 'charges', 'billing_operations'] as $table) { $history[$table] = DB::table($table)->orderBy('id')->get()->toJson(); }
        $packageIds = array_map(fn ($plan) => $plan->id, $plans);
        $menus = DB::table('plan_solutions')->where('plan_id', $plans['pro']->id)->where('commercial_solution_id', CommercialSolution::where('slug', 'menu')->value('id'))->orderBy('id')->get()->toJson();
        app(CommercialCatalogInitializer::class)->initializeOffers(true, true);
        app(CommercialCatalogInitializer::class)->initializeOffers(true, true);
        foreach ($history as $table => $snapshot) { $this->assertSame($snapshot, DB::table($table)->orderBy('id')->get()->toJson()); }
        $this->assertFalse($plans['pro']->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'menu'))->exists());
        $this->assertTrue($old['pro']->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'menu'))->exists());
        foreach (['basico' => 1, 'pro' => 10] as $key => $capacity) {
            $plan = $plans[$key]->fresh();
            $this->assertSame($key === 'basico' ? '399.00' : '799.00', $plan->price);
            $this->assertSame($capacity, $plan->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'appointments'))->first()->limits->staff_count);
            $snapshot = DB::transaction(fn () => app(CommercialTerms::class)->freeze($plan));
            $agenda = collect($snapshot['solutions'])->firstWhere('commercial_solution_id', CommercialSolution::where('slug', 'appointments')->value('id'));
            $this->assertSame(['staff_count' => $capacity], $agenda['limits']);
        }
        $this->assertSame(['staff_count' => 500], (array) $old['basico']->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'appointments'))->first()->limits);
        $this->assertSame(['staff_count' => 10], (array) $old['pro']->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'appointments'))->first()->limits);
        Http::assertNothingSent();
    }

    public function test_confirmed_launch_catalog_repairs_missing_package_inclusions(): void
    {
        $plans = $this->packages();
        $plans['pro']->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'appointments'))->delete();
        app(CommercialCatalogInitializer::class)->initializeOffers(true, true);
        $this->assertDatabaseCount('commercial_service_levels', 12);
        $this->assertSame(1, $plans['basico']->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'appointments'))->first()->limits->staff_count);
        $this->assertSame(10, $plans['pro']->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'appointments'))->first()->limits->staff_count);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_duplicate_names_and_incompatible_capacities_are_not_overwritten(): void
    {
        Plan::create(['slug' => 'other-menu', 'name' => 'Menú Esencial', 'price' => 129, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        try { app(CommercialCatalogInitializer::class)->initializeOffers(); $this->fail('Expected name collision'); }
        catch (\RuntimeException $error) { $this->assertStringContainsString('Otra oferta', $error->getMessage()); }
        $this->assertDatabaseMissing('plans', ['slug' => 'menu-esencial']);
        $this->assertDatabaseCount('commercial_service_levels', 3);
    }

    public function test_level_panel_and_updates_require_internal_permission(): void
    {
        app(CommercialCatalogInitializer::class)->initializeOffers();
        $level = CommercialServiceLevel::where('metric', 'menu_views_monthly')->first();
        $input = ['name' => 'Esencial', 'monthly_price' => 139, 'is_active' => 1];
        $page = $this->actingAs(User::factory()->superAdmin()->create())->get('/admin/commercial-solutions')->assertOk()->assertSee('Niveles comerciales')->assertSee('Profesionales activos')->assertSee('no habilitan mejoras automáticas');
        if ($directory = getenv('COMMERCIAL_OFFERS_PREVIEW')) {
            if (! is_dir($directory)) { mkdir($directory, 0777, true); }
            file_put_contents($directory.'/catalog.html', $page->getContent());
        }
        $this->put(route('admin.commercial-solutions.levels.update', $level), $input)->assertSessionHasNoErrors();
        $this->assertSame('139.00', $level->fresh()->monthly_price);
        $this->assertSame('129.00', Plan::where('slug', 'menu-esencial')->first()->price);
        $user = User::factory()->create();
        $org = Organization::create(['name' => 'Otra', 'slug' => 'other']);
        $org->users()->attach($user, ['role' => 'organization_admin', 'is_active' => true]);
        $this->actingAs($user)->get('/admin/commercial-solutions')->assertForbidden();
        $this->put(route('admin.commercial-solutions.levels.update', $level), $input)->assertForbidden();
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_fixture_scenarios_repeat_without_changing_existing_contracts_or_loyalty(): void
    {
        User::factory()->superAdmin()->create();
        $this->seed(SaasDemoSeeder::class);
        $contracts = DB::table('subscriptions')->orderBy('id')->get()->toJson();
        $consumers = DB::table('loyalty_customers')->orderBy('id')->get()->toJson();
        $this->seed(SaasDemoSeeder::class);
        $this->assertSame($contracts, DB::table('subscriptions')->orderBy('id')->get()->toJson());
        $this->assertSame($consumers, DB::table('loyalty_customers')->orderBy('id')->get()->toJson());
        $this->assertSame(11, Organization::where('slug', 'like', 'demo-commercial-%')->count());
        $this->assertSame(13, Subscription::count());
        foreach (['basico' => 1, 'pro' => 10] as $key => $capacity) {
            $org = Organization::where('slug', 'demo-commercial-'.$key)->first();
            $this->assertSame($capacity, $org->currentSubscription->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'appointments'))->first()->limits->staff_count);
        }
        app()->detectEnvironment(fn () => 'production');
        $this->expectException(\RuntimeException::class);
        app(SaasDemoSeeder::class)->run();
    }

    public function test_initialization_command_requires_explicit_confirmation(): void
    {
        $this->artisan('commercial:initialize-offers')->assertFailed();
        $this->assertDatabaseCount('commercial_service_levels', 3);
        $this->artisan('commercial:initialize-offers', ['--confirm' => true])->assertSuccessful();
        $this->assertDatabaseCount('commercial_service_levels', 12);
    }
}
