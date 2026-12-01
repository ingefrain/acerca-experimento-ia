<?php

namespace Tests\Feature;

use App\Models\CommercialSolution;
use App\Models\Plan;
use App\Models\Organization;
use App\Services\CommercialCatalogInitializer;
use Database\Seeders\SaasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CompletedCommercialCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_equivalent_individual_offer_is_reused_under_an_existing_key(): void
    {
        app(CommercialCatalogInitializer::class)->initialize();
        $agenda = CommercialSolution::where('slug', 'appointments')->first();
        $plan = Plan::create(['slug' => 'agenda-esencial', 'name' => 'Agenda Esencial', 'price' => 249, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $plan->solutions()->create(['commercial_solution_id' => $agenda->id, 'limits' => ['staff_count' => 1]]);
        $offers = app(CommercialCatalogInitializer::class)->initializeOffers();
        $this->assertSame($plan->id, $offers['agenda']->id);
        $this->assertDatabaseMissing('plans', ['slug' => 'agenda']);
        $this->assertDatabaseCount('plans', 12);
        app(CommercialCatalogInitializer::class)->initializeOffers();
        $this->assertDatabaseCount('plans', 12);
    }

    public function test_undefined_menu_capacity_is_never_treated_as_unlimited(): void
    {
        app(CommercialCatalogInitializer::class)->initialize();
        $menu = CommercialSolution::where('slug', 'menu')->first();
        $plan = Plan::create(['slug' => 'legacy-menu', 'name' => 'Menú histórico', 'price' => 349, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $plan->solutions()->create(['commercial_solution_id' => $menu->id, 'limits' => ['branch_count' => 1]]);
        app(CommercialCatalogInitializer::class)->initializeOffers();
        $this->assertSame(['branch_count' => 1], (array) $plan->solutions()->sole()->limits);
        $unlimited = Plan::where('slug', 'menu-ilimitado')->first()->solutions()->sole();
        $this->assertTrue(array_key_exists('menu_views_monthly', (array) $unlimited->limits));
        $this->assertNull($unlimited->limits->menu_views_monthly);
        $this->assertDatabaseCount('plans', 13);
    }

    public function test_isolated_fixtures_cover_nine_levels_and_repeat_without_payments_or_consumers(): void
    {
        app(CommercialCatalogInitializer::class)->initialize();
        $agenda = CommercialSolution::where('slug', 'appointments')->first();
        foreach (['basico' => [399, 1], 'pro' => [799, 10]] as $slug => [$price, $capacity]) {
            $plan = Plan::create(['slug' => $slug, 'name' => $slug, 'price' => $price, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
            $plan->solutions()->create(['commercial_solution_id' => $agenda->id, 'limits' => ['staff_count' => $capacity]]);
        }
        app(SaasDemoSeeder::class)->run(true);
        $history = DB::table('subscriptions')->orderBy('id')->get()->toJson();
        app(SaasDemoSeeder::class)->run(true);
        $this->assertSame($history, DB::table('subscriptions')->orderBy('id')->get()->toJson());
        $this->assertSame(14, Organization::count());
        $this->assertDatabaseCount('commercial_service_levels', 12);
        $this->assertDatabaseCount('charges', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('loyalty_customers', 0);
        $this->assertSame(12, DB::table('subscriptions')->whereNotIn('plan_id', Plan::whereIn('slug', ['basico', 'pro'])->pluck('id'))->count());
        app()->detectEnvironment(fn () => 'production');
        $this->expectException(\RuntimeException::class);
        app(SaasDemoSeeder::class)->run(true);
    }
}
