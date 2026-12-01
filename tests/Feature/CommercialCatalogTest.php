<?php

namespace Tests\Feature;

use App\Models\CommercialSolution;
use App\Models\Plan;
use App\Models\SubscriptionSolution;
use App\Models\User;
use App\Services\BillingService;
use App\Services\CommercialSolutionMetrics;
use App\Services\CommercialTerms;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class CommercialCatalogTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function solution(string $slug = 'menu'): CommercialSolution
    {
        return CommercialSolution::create(['name' => 'Solución '.$slug, 'slug' => $slug, 'commercial_layer' => 'conversion', 'is_active' => true]);
    }

    private function input(CommercialSolution $solution, array $metrics = []): array
    {
        return ['solutions' => [$solution->id => ['included' => '1', 'metrics' => $metrics]]];
    }

    public function test_catalog_create_edit_unique_slug_layer_and_state(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $data = ['capability' => 'menu', 'name' => 'Menú', 'slug' => 'menu', 'commercial_layer' => 'conversion', 'is_active' => '1'];
        $this->post(route('admin.commercial-solutions.store'), $data)->assertSessionHasNoErrors();
        $solution = CommercialSolution::sole();
        $this->post(route('admin.commercial-solutions.store'), $data)->assertSessionHasErrors('slug');
        $this->post(route('admin.commercial-solutions.store'), array_replace($data, ['slug' => 'invalid-layer', 'commercial_layer' => 'inventada']))->assertSessionHasErrors('commercial_layer');
        $this->post(route('admin.commercial-solutions.store'), array_replace($data, ['capability' => 'leads', 'slug' => 'leads']))->assertUnprocessable();
        $this->put(route('admin.commercial-solutions.update', $solution), array_replace($data, ['name' => 'Menú nuevo', 'description' => 'Detalle', 'is_active' => '0']))->assertSessionHasNoErrors();
        $this->assertFalse($solution->fresh()->is_active);
        $this->assertSame('Detalle', $solution->fresh()->description);
        $this->put(route('admin.commercial-solutions.update', $solution), array_replace($data, ['slug' => 'otro']))->assertSessionHasErrors('slug');
        $this->get(route('admin.commercial-solutions.index'))->assertOk()->assertSee('Menú nuevo')->assertSee('Inactiva');
    }

    #[DataProvider('invalidLimits')]
    public function test_strict_domain_limits_reject_invalid_values(mixed $limits): void
    {
        $this->expectException(ValidationException::class);
        CommercialSolutionMetrics::validate('menu', $limits);
    }

    public static function invalidLimits(): array
    {
        return [[['staff_count' => 1]], [['unknown' => 1]], [['branch_count' => '3']], [['branch_count' => 0]],
            [['branch_count' => -1]], [['branch_count' => 1.5]], [['branch_count' => true]], [['branch_count' => []]],
            [['branch_count' => new \stdClass]], [[1, 2]], ['{}'], [null]];
    }

    public function test_registry_and_empty_and_unlimited_are_distinct(): void
    {
        $menu = $this->solution();
        $agenda = $this->solution('appointments');
        $row = $this->plan->solutions()->create(['commercial_solution_id' => $menu->id, 'limits' => []]);
        $this->assertSame('{}', DB::table('plan_solutions')->where('id', $row->id)->value('limits'));
        $this->assertSame([], (array) $row->fresh()->limits);
        $other = $this->plan->solutions()->create(['commercial_solution_id' => $agenda->id, 'limits' => ['staff_count' => null]]);
        $this->assertTrue(property_exists($other->fresh()->limits, 'staff_count'));
        $this->assertNull($other->fresh()->limits->staff_count);
        $this->assertSame('monthly', CommercialSolutionMetrics::forSolution('menu')['menu_views_monthly']['period']);
        $this->assertSame('capacity', CommercialSolutionMetrics::forSolution('appointments')['staff_count']['type']);
        $this->assertSame([], CommercialSolutionMetrics::forSolution('leads'));
    }

    public function test_plan_selection_multiple_offers_and_immutable_subscription_snapshot(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin);
        $menu = $this->solution();
        $agenda = $this->solution('appointments');
        $payload = $this->input($menu, ['branch_count' => ['mode' => 'value', 'value' => '2'], 'menu_views_monthly' => ['mode' => 'unlimited']]);
        $payload['solutions'] += $this->input($agenda)['solutions'];
        $this->put(route('admin.plans.solutions', $this->plan), $payload)->assertSessionHasNoErrors();
        $second = Plan::create(['name' => 'Otro', 'slug' => 'other', 'price' => '1', 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        app(CommercialTerms::class)->savePlan($second, $payload);
        $this->assertDatabaseCount('plan_solutions', 4);
        $subscription = app(BillingService::class)->subscribe($this->a, ['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => '2026-10-05']);
        $this->assertCount(2, $subscription->solutions);
        $this->assertNotNull($subscription->commercial_terms_confirmed_at);
        $this->assertSame($admin->id, $subscription->commercial_terms_confirmed_by);
        $this->assertSame(config('acerca.timezone'), $subscription->usage_timezone);
        $menu->update(['name' => 'Nombre cambiado']);
        app(CommercialTerms::class)->savePlan($this->plan, []);
        $copy = $subscription->solutions()->where('commercial_solution_id', $menu->id)->firstOrFail();
        $this->assertSame('Solución menu', $copy->solution_name_snapshot);
        $this->assertSame(2, $copy->limits->branch_count);
        $this->assertNull($copy->limits->menu_views_monthly);
        $this->get(route('admin.organizations.show', ['organization' => $this->a, 'section' => 'subscription']))->assertOk()->assertSee('Solución menu')->assertSee('Sin límite');
        $this->get('/admin/plans')->assertOk()->assertSee('Soluciones incluidas')->assertDontSee('Sincronizar con Mercado Pago');
    }

    public function test_database_rejects_duplicate_plan_solution_pair(): void
    {
        $data = ['commercial_solution_id' => $this->solution()->id, 'limits' => []];
        $this->plan->solutions()->create($data);
        $this->expectException(QueryException::class);
        $this->plan->solutions()->create($data);
    }

    public function test_database_rejects_duplicate_contract_solution_pair(): void
    {
        $sub = $this->a->currentSubscription;
        $data = ['commercial_solution_id' => $this->solution()->id, 'solution_name_snapshot' => 'Menú', 'limits' => []];
        $sub->solutions()->create($data);
        $this->expectException(QueryException::class);
        $sub->solutions()->create($data);
    }

    public function test_form_rejects_unknown_nested_keys_and_invalid_integer_without_erasing_offer(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $menu = $this->solution();
        app(CommercialTerms::class)->savePlan($this->plan, $this->input($menu));
        foreach (['0', '-1', '1.1', '01', '9223372036854775808', 'abc'] as $value) {
            $this->put(route('admin.plans.solutions', $this->plan), $this->input($menu, ['branch_count' => ['mode' => 'value', 'value' => $value]]))->assertSessionHasErrors();
        }
        $this->put(route('admin.plans.solutions', $this->plan), $this->input($menu, ['staff_count' => ['mode' => 'value', 'value' => '3']]))->assertSessionHasErrors();
        $this->put(route('admin.plans.solutions', $this->plan), ['solutions' => [$menu->id => ['included' => 1, 'limits' => ['branch_count' => '3']]]])->assertSessionHasErrors();
        $this->assertDatabaseCount('plan_solutions', 1);
    }

    public function test_contracts_are_scoped_and_customer_roles_cannot_edit_catalog_or_terms(): void
    {
        $solution = $this->solution();
        $contract = $this->a->currentSubscription;
        $this->actingAs(User::factory()->superAdmin()->create());
        foreach (['organization_admin', 'organization_editor', 'organization_viewer'] as $role) {
            $this->role($role);
            $this->actingAs($this->client);
            $this->get('/admin/commercial-solutions')->assertForbidden();
            $this->post('/admin/commercial-solutions', [])->assertForbidden();
            $this->put(route('admin.commercial-solutions.update', $solution), [])->assertForbidden();
            $this->put(route('admin.plans.solutions', $this->plan), [])->assertForbidden();
        }
        $this->assertDatabaseCount('subscription_solutions', 0);
    }

    public function test_subscription_snapshot_failure_rolls_back_whole_contract_and_previous_current_flag(): void
    {
        $menu = $this->solution();
        app(CommercialTerms::class)->savePlan($this->plan, $this->input($menu));
        $previous = $this->a->currentSubscription;
        SubscriptionSolution::creating(fn () => throw new \RuntimeException('Simulated storage failure'));
        try {
            app(BillingService::class)->subscribe($this->a, ['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => '2026-10-05']);
            $this->fail('Expected failure');
        } catch (\RuntimeException $error) {
            $this->assertSame('Simulated storage failure', $error->getMessage());
        } finally {
            SubscriptionSolution::flushEventListeners();
            SubscriptionSolution::clearBootedModels();
        }
        $this->assertTrue($previous->fresh()->is_current);
        $this->assertSame(1, $this->a->subscriptions()->count());
        $this->assertDatabaseCount('subscription_solutions', 0);
    }

    public function test_inactive_solution_does_not_revoke_existing_offer(): void
    {
        $menu = $this->solution();
        app(CommercialTerms::class)->savePlan($this->plan, $this->input($menu));
        $menu->update(['is_active' => false]);
        app(CommercialTerms::class)->savePlan($this->plan, $this->input($menu));
        $this->assertDatabaseCount('plan_solutions', 1);
        app(CommercialTerms::class)->savePlan($this->plan, []);
        $this->expectException(ValidationException::class);
        app(CommercialTerms::class)->savePlan($this->plan, $this->input($menu));
    }

    public function test_removing_confirmation_user_preserves_contract_history(): void
    {
        $actor = User::factory()->superAdmin()->create();
        $contract = $this->a->currentSubscription;
        app(CommercialTerms::class)->apply($contract, ['solutions' => [], 'confirmed' => true, 'usage_timezone' => config('acerca.timezone')], $actor->id);
        $actor->delete();
        $this->assertNotNull($contract->fresh()->commercial_terms_confirmed_at);
        $this->assertNull($contract->fresh()->commercial_terms_confirmed_by);
    }

    #[\PHPUnit\Framework\Attributes\Group('sqlite-memory-contract')]
    public function test_migration_up_down_preserves_partial_and_expression_indexes_and_legacy_contracts(): void
    {
        $indexes = fn () => collect(DB::select("SELECT name, sql FROM sqlite_master WHERE type='index' AND tbl_name='subscriptions' AND sql IS NOT NULL ORDER BY name"))->mapWithKeys(fn ($row) => [$row->name => $row->sql])->all();
        $before = $indexes();
        $this->assertStringContainsString('WHERE is_current = true', $before['subscriptions_one_current']);
        $this->assertStringContainsString('COALESCE', $before['subscriptions_remote_unique']);
        $this->a->currentSubscription->update(['is_current' => false]);
        $this->a->subscriptions()->create(['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => now(), 'amount' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        // Reverse the newer dependent migration first, as a real rollback would.
        // SQLite rebuilds subscriptions when dropping a column.
        $history = require database_path('migrations/2026_11_08_000001_add_subscription_transition_metadata.php');
        $history->down();
        $migration = require database_path('migrations/2026_09_25_000001_create_commercial_catalog.php');
        $migration->down();
        $this->assertSame($before, $indexes());
        $migration->up();
        $this->assertSame($before, $indexes());
        $this->assertSame(2, $this->a->subscriptions()->count());
        $this->assertSame(0, $this->a->subscriptions()->whereNotNull('commercial_terms_confirmed_at')->count());
        $history->up();
        $this->assertSame(3, DB::table('sqlite_master')->where('type', 'trigger')->where('name', 'like', 'subscription_history_%')->count());
    }
}
