<?php

namespace Tests\Feature;

use App\Models\{CommercialSolution, Plan};
use App\Services\{CommercialCatalogInitializer, Money};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductSheetCatalogInitializationTest extends TestCase
{
    use RefreshDatabase;

    private function snapshot(): array
    {
        $rows = [];
        foreach (['commercial_solutions', 'commercial_service_levels', 'plans', 'plan_solutions',
            'subscriptions', 'subscription_solutions', 'charges', 'payments'] as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        return $rows;
    }

    public function test_empty_catalog_creates_all_three_active_offers_and_repeats_without_changes(): void
    {
        $this->assertIsolatedDatabase();
        $this->assertDatabaseCount('commercial_solutions', 0);
        $this->assertDatabaseCount('plans', 0);
        $catalog = app(CommercialCatalogInitializer::class);
        $catalog->initializeOffers(); // Intentionally no preceding initialize() to mask database defaults.
        $solution = CommercialSolution::where('slug', 'product-sheets')->sole();
        $this->assertTrue($solution->is_active);
        foreach (['esencial' => ['essential', 100, 99], 'negocio' => ['business', 500, 199],
            'superior' => ['superior', 2000, 349]] as $slug => [$key, $capacity, $price]) {
            $plan = Plan::where('slug', 'fichas-'.$slug)->sole();
            $level = $solution->levels()->where('key', $key)->sole();
            $this->assertTrue($plan->is_active);
            $this->assertTrue($level->is_active);
            $this->assertSame('MXN', $plan->currency);
            $this->assertSame('monthly', $plan->billing_interval);
            $this->assertSame($price * 100, Money::cents($plan->price));
            $this->assertSame($price * 100, Money::cents($level->monthly_price));
            $this->assertSame('active_product_sheets', $level->metric);
            $this->assertSame($capacity, $level->capacity);
            $this->assertSame(['active_product_sheets' => $capacity], (array) $plan->solutions()->sole()->limits);
        }
        $before = $this->snapshot();
        $this->travel(1)->days();
        $catalog->initializeOffers();
        $this->assertSame($before, $this->snapshot());
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseCount('charges', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_intentionally_disabled_existing_offer_stays_disabled(): void
    {
        $catalog = app(CommercialCatalogInitializer::class);
        $catalog->initializeOffers();
        Plan::where('slug', 'fichas-esencial')->sole()->update(['is_active' => false]);
        $before = $this->snapshot();
        $this->travel(1)->days();
        $catalog->initializeOffers();
        $this->assertSame($before, $this->snapshot());
        $this->assertFalse(Plan::where('slug', 'fichas-esencial')->sole()->is_active);
        $this->assertTrue(Plan::where('slug', 'fichas-negocio')->sole()->is_active);
        $this->assertTrue(Plan::where('slug', 'fichas-superior')->sole()->is_active);
    }

    public function test_new_offers_respect_intentionally_disabled_solution(): void
    {
        $solution = CommercialSolution::create(['slug' => 'product-sheets', 'name' => 'Fichas de producto',
            'commercial_layer' => 'adquisicion', 'is_active' => false]);
        $before = $solution->fresh()->getAttributes();
        app(CommercialCatalogInitializer::class)->initializeOffers();
        $this->assertSame($before, $solution->fresh()->getAttributes());
        foreach (['esencial', 'negocio', 'superior'] as $slug) {
            $this->assertFalse(Plan::where('slug', 'fichas-'.$slug)->sole()->is_active);
        }
    }
}
