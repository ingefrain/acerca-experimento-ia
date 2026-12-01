<?php

namespace Tests\Feature;

use App\Models\CommercialServiceLevel;
use App\Models\LoyaltyCustomer;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\BillingService;
use App\Services\LoyaltyCommercial;
use Database\Seeders\LoyaltyCommercialCatalogSeeder;
use Database\Seeders\LoyaltyCommercialDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LoyaltyServiceCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->seed(LoyaltyCommercialCatalogSeeder::class);
    }

    private function contract(string $slug = 'fidelizacion-esencial')
    {
        $org = Organization::create(['name' => 'Empresa ficticia', 'slug' => 'catalog-'.bin2hex(random_bytes(4)), 'is_active' => true]);
        $plan = Plan::where('slug', $slug)->firstOrFail();
        $subscription = app(BillingService::class)->subscribe($org, ['plan_id' => $plan->id, 'status' => 'active',
            'starts_at' => now()->subDays(10)->toDateString(), 'renews_at' => now()->addDays(20)->toDateString()]);
        return [$org, $subscription];
    }

    public function test_catalog_is_repeatable_preserves_edited_prices_and_has_only_loyalty_plans(): void
    {
        Plan::where('slug', 'fidelizacion-negocio')->firstOrFail()->update(['price' => 159]);
        CommercialServiceLevel::where('key', 'business')->firstOrFail()->update(['monthly_price' => 169]);
        $this->seed(LoyaltyCommercialCatalogSeeder::class);
        $this->assertSame(3, Plan::count());
        $this->assertSame(3, CommercialServiceLevel::count());
        $this->assertSame('159.00', Plan::where('slug', 'fidelizacion-negocio')->first()->price);
        $this->assertSame('169.00', CommercialServiceLevel::where('key', 'business')->first()->monthly_price);
        foreach (['esencial' => 500, 'negocio' => 1000, 'ilimitado' => null] as $slug => $capacity) {
            $rows = Plan::where('slug', 'fidelizacion-'.$slug)->first()->solutions;
            $this->assertCount(1, $rows);
            $this->assertSame('loyalty', $rows->first()->commercialSolution->slug);
            $this->assertSame(['active_customers' => $capacity], (array) $rows->first()->limits);
        }
        $this->assertSame(0, Organization::count());
        Http::assertNothingSent();
    }

    public function test_conflicting_plan_is_reported_without_rewriting_its_contract(): void
    {
        [$org, $sub] = $this->contract('fidelizacion-ilimitado');
        $plan = $sub->plan;
        $plan->solutions()->first()->update(['limits' => ['active_customers' => 1000]]);
        try { $this->seed(LoyaltyCommercialCatalogSeeder::class); $this->fail('Expected conflict'); }
        catch (\RuntimeException $error) { $this->assertStringContainsString('Capacidad incompatible', $error->getMessage()); }
        $this->assertSame(['active_customers' => null], (array) app(LoyaltyCommercial::class)->solution($sub)->limits);
        $this->assertSame('249.00', $sub->fresh()->amount);
        $this->assertSame(['active_customers' => 1000], (array) $plan->solutions()->first()->limits);
    }

    public function test_agreed_supplement_and_old_orders_survive_catalog_price_edits(): void
    {
        [$org, $sub] = $this->contract();
        $commercial = app(LoyaltyCommercial::class);
        $billing = app(BillingService::class);
        $old = $billing->charge($org, ['kind' => 'subscription', 'subscription_id' => $sub->id, 'amount' => 99, 'due_date' => now(), 'concept' => 'Anterior']);
        $commercial->changeTier($org, 'business');
        $new = $billing->charge($org, ['kind' => 'subscription', 'subscription_id' => $sub->id, 'amount' => 149, 'due_date' => now(), 'concept' => 'Con mejora']);
        CommercialServiceLevel::where('key', 'essential')->first()->update(['monthly_price' => 119]);
        CommercialServiceLevel::where('key', 'business')->first()->update(['monthly_price' => 189]);
        $this->assertSame(5000, $commercial->surchargeCents($sub));
        $this->assertSame(14900, $commercial->monthlyCents($sub));
        $this->assertSame(0, $commercial->surchargeCents($sub, 'essential'));
        $this->assertSame('99.00', $old->fresh()->amount);
        $this->assertSame('0.00', $old->fresh()->loyalty_surcharge_snapshot);
        $this->assertSame('149.00', $new->fresh()->amount);
        $this->assertSame('50.00', $new->fresh()->loyalty_surcharge_snapshot);
        [$other, $otherSub] = $this->contract();
        $commercial->changeTier($other, 'business');
        $this->assertSame(7000, $commercial->surchargeCents($otherSub));
        $this->assertSame(5000, $commercial->surchargeCents($sub));
        Http::assertNothingSent();
    }

    public function test_price_administration_requires_internal_privileges_and_preserves_contract(): void
    {
        [$org, $sub] = $this->contract();
        $admin = User::factory()->create();
        $org->users()->attach($admin, ['role' => 'organization_admin', 'is_active' => true]);
        $level = CommercialServiceLevel::where('key', 'business')->first();
        $path = '/admin/commercial-solutions/levels/'.$level->id;
        $this->actingAs($admin)->put($path, ['name' => 'Negocio', 'monthly_price' => 179, 'is_active' => 1])->assertForbidden();
        $internal = User::factory()->superAdmin()->create();
        $this->actingAs($internal)->put($path, ['name' => 'Negocio', 'monthly_price' => 179, 'is_active' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('179.00', $level->fresh()->monthly_price);
        $this->assertSame('99.00', $sub->fresh()->amount);
        $this->get('/admin/commercial-solutions')->assertOk()->assertSee('Capacidades y precios de ampliación');
        $this->get('/admin/plans')->assertOk()->assertDontSee('Sincronizar con Mercado Pago')->assertDontSee('Sin sincronizar')->assertSee('Los contratos vigentes conservan sus valores.');
    }

    public function test_commercial_fixtures_preserve_existing_history_and_remain_repeatable(): void
    {
        User::factory()->superAdmin()->create();
        $this->seed(LoyaltyCommercialDemoSeeder::class);
        $customers = DB::table('loyalty_customers')->orderBy('id')->get()->toJson();
        $visits = DB::table('loyalty_visits')->orderBy('id')->get()->toJson();
        $rewards = DB::table('loyalty_rewards')->orderBy('id')->get()->toJson();
        $subscriptions = DB::table('subscriptions')->orderBy('id')->get()->toJson();
        $this->seed(LoyaltyCommercialDemoSeeder::class);
        $this->assertSame($customers, DB::table('loyalty_customers')->orderBy('id')->get()->toJson());
        $this->assertSame($visits, DB::table('loyalty_visits')->orderBy('id')->get()->toJson());
        $this->assertSame($rewards, DB::table('loyalty_rewards')->orderBy('id')->get()->toJson());
        $this->assertSame($subscriptions, DB::table('subscriptions')->orderBy('id')->get()->toJson());
        $this->assertSame(67, LoyaltyCustomer::count());
        $commercial = app(LoyaltyCommercial::class);
        $org = Organization::where('slug', 'barberia-acerca')->first();
        $profile = $commercial->profile($org);
        $this->assertSame([30, null, null, null], [$profile['active'], $profile['capacity'], $profile['available'], $profile['percent']]);
        $this->assertNull($commercial->profile(Organization::where('slug', 'demo-loyalty-legacy')->first())['tier']);
        foreach (['essential' => 500, 'business' => 1000, 'unlimited' => null, 'package-business' => 1000, 'package-unlimited' => null] as $key => $capacity) {
            $this->assertSame($capacity, $commercial->profile(Organization::where('slug', 'demo-loyalty-'.$key)->first())['capacity']);
        }
        $actor = User::where('is_super_admin', true)->first();
        $response = $this->actingAs($actor)->get('/admin/loyalty?organization_id='.$org->id.'&page=2')->assertOk()->assertSee('admin-pagination')->assertSee('Página anterior')->assertDontSee('w-5 h-5');
        if ($directory = getenv('LOYALTY_CATALOG_PREVIEW')) {
            if (! is_dir($directory.'/preview')) { mkdir($directory.'/preview', 0777, true); }
            $routes = ['/admin/loyalty?organization_id='.$org->id.'&page=1' => 'loyalty-1', '/admin/loyalty?organization_id='.$org->id.'&page=2' => 'loyalty-2'];
            foreach (['loyalty-2' => $response, 'loyalty-1' => $this->get('/admin/loyalty?organization_id='.$org->id.'&page=1'),
                'clients' => $this->get('/admin/clients'), 'billing' => $this->get('/admin/billing')] as $name => $page) {
                $page->assertOk();
                $html = \Tests\Fixtures\VisualPageExporter::render($page->getContent(), $routes);
                file_put_contents($directory.'/preview/'.$name.'.html', str_replace('/assets/', 'http://localhost/acerca/site/public/assets/', $html));
            }
        }
        Http::assertNothingSent();
    }

    public function test_legacy_contract_without_capacity_is_not_upgraded_or_assigned_unlimited(): void
    {
        [$org, $sub] = $this->contract();
        $row = app(LoyaltyCommercial::class)->solution($sub);
        $row->update(['limits' => [], 'loyalty_included_price' => null, 'loyalty_supplement' => null]);
        $before = $row->fresh()->toArray();
        $this->seed(LoyaltyCommercialCatalogSeeder::class);
        $this->assertEquals($before, $row->fresh()->toArray());
        $this->assertNull(app(LoyaltyCommercial::class)->profile($org)['tier']);
    }

    public function test_migration_preserves_legacy_agreed_prices_without_assigning_missing_capacity(): void
    {
        [$org, $sub] = $this->contract();
        [$other, $unknown] = $this->contract();
        $commercial = app(LoyaltyCommercial::class);
        $commercial->changeTier($org, 'business');
        $commercial->solution($unknown)->update(['limits' => []]);
        DB::table('subscription_solutions')->update(['loyalty_included_price' => null, 'loyalty_supplement' => null]);
        $migration = require database_path('migrations/2026_10_10_000007_add_commercial_service_levels.php');
        $migration->down();
        $migration->up();
        $this->assertSame('99.00', $commercial->solution($sub)->loyalty_included_price);
        $this->assertSame('50.00', $commercial->solution($sub)->loyalty_supplement);
        $this->assertNull($commercial->solution($unknown)->loyalty_included_price);
        $this->assertSame('99.00', $sub->fresh()->amount);
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_inactive_level_cannot_be_newly_contracted_but_existing_contract_remains_valid(): void
    {
        [$org, $sub] = $this->contract('fidelizacion-negocio');
        CommercialServiceLevel::where('key', 'business')->first()->update(['is_active' => false]);
        $this->assertSame(1000, app(LoyaltyCommercial::class)->profile($org)['capacity']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->contract('fidelizacion-negocio');
    }

    public function test_development_fixtures_are_rejected_in_production_without_creating_records(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        try { (new LoyaltyCommercialDemoSeeder)->run(); $this->fail('Production fixtures must be rejected'); }
        catch (\RuntimeException $error) { $this->assertStringContainsString('Fixtures permitidos', $error->getMessage()); }
        $this->assertSame(0, Organization::count());
        $this->assertSame(0, LoyaltyCustomer::count());
        Http::assertNothingSent();
    }
}
