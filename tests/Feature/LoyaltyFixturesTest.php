<?php

namespace Tests\Feature;

use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyVisit;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\LoyaltyOperations;
use Database\Seeders\LoyaltyDemoSeeder;
use Database\Seeders\SaasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Fixtures\VisualPageExporter;
use Tests\TestCase;

class LoyaltyFixturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_seeder_populates_both_organizations_and_is_repeatable_without_resetting_progress(): void
    {
        $actor = User::factory()->superAdmin()->create();
        $this->seed(SaasDemoSeeder::class);
        $this->assertSame(60, LoyaltyCustomer::count());
        $fixtureOrganizations = Organization::whereIn('slug', ['barberia-acerca', 'cafe-acerca'])->get();
        $this->assertCount(2, $fixtureOrganizations);
        foreach ($fixtureOrganizations as $org) {
            $customers = LoyaltyCustomer::where('organization_id', $org->id)->with('cards')->get();
            $this->assertSame(30, $customers->count());
            $this->assertSame(4, $customers->whereNotNull('public_token')->count());
            $this->assertSame(5, $customers->filter(fn ($customer) => $customer->cards->isEmpty())->count());
            $this->assertSame(15, $customers->filter(fn ($customer) => $customer->cards->count() === 1 && $customer->cards->first()->visits_count < 10)->count());
            $this->assertSame(5, $customers->filter(fn ($customer) => $customer->cards->count() === 1 && $customer->cards->first()->completed_at)->count());
            $this->assertSame(5, $customers->filter(fn ($customer) => $customer->cards->count() === 3)->count());
            $this->assertSame(231, LoyaltyVisit::where('organization_id', $org->id)->count());
            $this->assertSame(38, LoyaltyReward::where('organization_id', $org->id)->count());
            $this->assertSame(0, LoyaltyReward::where('organization_id', $org->id)->whereNull('redeemed_at')->count());
            $this->assertSame(38, LoyaltyReward::where('organization_id', $org->id)->whereNotNull('redeemed_at')->count());
            foreach ($customers as $customer) {
                $this->assertStringStartsWith('000', $customer->phone_normalized);
                foreach ($customer->cards as $card) {
                    $this->assertSame($card->visits_count, $card->visits()->count());
                    $this->assertSame($card->visits_count === $card->visits_required, $card->completed_at !== null);
                }
            }
        }
        $this->assertGreaterThan(2, LoyaltyVisit::selectRaw('count(distinct visited_at) AS total')->first()->total);
        $customer = LoyaltyCustomer::firstOrFail();
        $visit = app(LoyaltyOperations::class)->visit($customer->organization_id, $customer->id, $actor->id, (string) Str::uuid());
        app(LoyaltyOperations::class)->void($customer->organization_id, $customer->id, $visit->id, $actor->id, 'Corrección ficticia de prueba');
        $customer->forceFill(['public_token' => null])->save();
        $snapshot = $this->snapshot();
        $this->seed(LoyaltyDemoSeeder::class);
        $this->assertSame($snapshot, $this->snapshot());
        $this->actingAs($actor)->get('/admin/loyalty?organization_id='.$customer->organization_id.'&q=0000000001')->assertOk()->assertSee($customer->name);
        $this->assertSame(2, LoyaltyCustomer::where('phone_normalized', '0000000001')->count());
        if ($directory = getenv('LOYALTY_PREVIEW_DIRECTORY')) {
            $publicCustomer = LoyaltyCustomer::where('organization_id', $customer->organization_id)->where('phone_normalized', '0000000008')->firstOrFail();
            $public = $this->get(route('loyalty.public', ['token' => $publicCustomer->public_token]))->assertOk()->assertSee('3 / 10');
            file_put_contents($directory.'/public-partial.html', str_replace('http://localhost/assets/', 'http://localhost/acerca/site/public/assets/', $public->getContent()));
            $owner = User::where('email', 'barberia@example.test')->firstOrFail();
            $response = $this->actingAs($owner)->get('/admin/loyalty')->assertOk()->assertSee('Consumidor ficticio');
            $html = VisualPageExporter::render($response->getContent(), []);
            $html = str_replace('/assets/', 'http://localhost/acerca/site/public/assets/', $html);
            file_put_contents($directory.'/populated-customers.html', $html);
        }
    }

    public function test_selected_organization_only_and_existing_customer_collision_are_safe(): void
    {
        User::factory()->superAdmin()->create();
        $this->seed(SaasDemoSeeder::class);
        $org = Organization::where('slug', 'barberia-acerca')->firstOrFail();
        $canary = Organization::create(['name' => 'Canary', 'slug' => 'canary']);
        $existing = LoyaltyCustomer::create(['organization_id' => $canary->id, 'name' => 'Registro conservado', 'phone_normalized' => '0000000001']);
        $before = $this->snapshot();
        app(LoyaltyDemoSeeder::class)->run(['barberia-acerca']);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame('Registro conservado', $existing->fresh()->name);
        $customer = LoyaltyCustomer::where('organization_id', $org->id)->where('phone_normalized', '0000000001')->firstOrFail();
        $customer->update(['name' => 'No sobrescribir']);
        $before = $this->snapshot();
        try {
            app(LoyaltyDemoSeeder::class)->run(['barberia-acerca']);
            $this->fail('Expected collision');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('no se sobrescribió', $error->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_production_and_non_demo_organization_are_rejected_without_writes(): void
    {
        User::factory()->superAdmin()->create();
        foreach (['production', 'local'] as $environment) {
            app()->detectEnvironment(fn () => $environment);
            try {
                app(LoyaltyDemoSeeder::class)->run(['canary']);
                $this->fail('Expected environment or fixture guard');
            } catch (\RuntimeException $error) {
                $this->assertSame(0, LoyaltyCustomer::count());
                $this->assertSame(0, LoyaltyProgram::count());
            }
        }
    }

    public function test_selected_fixture_org_is_populated_without_touching_the_other(): void
    {
        User::factory()->superAdmin()->create();
        $plan = Plan::create(['name' => 'Demo', 'slug' => 'demo', 'price' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        foreach (['barberia-acerca' => 'barberia@example.test', 'cafe-acerca' => 'cafe@example.test'] as $slug => $email) {
            $org = Organization::create(['name' => 'Fixture '.$slug, 'slug' => $slug]);
            $owner = User::factory()->create(['email' => $email]);
            $org->users()->attach($owner, ['role' => 'organization_admin', 'is_active' => true]);
            $org->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now(), 'renews_at' => now()->addMonth(), 'amount' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        }
        app(LoyaltyDemoSeeder::class)->run(['barberia-acerca']);
        $selected = Organization::where('slug', 'barberia-acerca')->firstOrFail();
        $other = Organization::where('slug', 'cafe-acerca')->firstOrFail();
        $this->assertSame(30, LoyaltyCustomer::where('organization_id', $selected->id)->count());
        $this->assertSame(0, LoyaltyCustomer::where('organization_id', $other->id)->count());
        $this->assertSame(0, LoyaltyProgram::where('organization_id', $other->id)->count());
    }

    public function test_local_guard_rejects_a_remote_connection_before_any_query(): void
    {
        app()->detectEnvironment(fn () => 'local');
        $default = config('database.default');
        config(['database.default' => 'pgsql', 'database.connections.pgsql.host' => 'remote.invalid', 'database.connections.pgsql.database' => 'acerca_dev']);
        try {
            app(LoyaltyDemoSeeder::class)->run();
            $this->fail('Expected local database guard');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('PostgreSQL local', $error->getMessage());
        } finally {
            config(['database.default' => $default]);
        }
        $this->assertSame(0, LoyaltyCustomer::count());
    }

    private function snapshot(): array
    {
        $result = [];
        foreach (['loyalty_programs', 'loyalty_milestones', 'loyalty_customers', 'loyalty_cards', 'loyalty_visits', 'loyalty_rewards'] as $table) {
            $result[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $result;
    }
}
