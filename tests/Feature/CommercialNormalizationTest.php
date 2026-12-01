<?php

namespace Tests\Feature;

use App\Models\CommercialSolution;
use App\Models\User;
use App\Services\AgendaSetupService;
use App\Services\BillingService;
use App\Services\CommercialCapabilities;
use App\Services\CommercialCatalogInitializer;
use App\Services\OnboardingProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class CommercialNormalizationTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    public function test_catalog_initialization_is_exact_and_idempotent(): void
    {
        $initializer = app(CommercialCatalogInitializer::class);
        $initializer->initialize();
        $ids = CommercialSolution::orderBy('slug')->pluck('id', 'slug')->all();
        $initializer->initialize();
        $this->assertSame($ids, CommercialSolution::orderBy('slug')->pluck('id', 'slug')->all());
        $this->assertCount(count(CommercialCapabilities::CATALOG), $ids);
        foreach (CommercialCapabilities::CATALOG as $slug => $fields) {
            $this->assertDatabaseHas('commercial_solutions', $fields + ['slug' => $slug, 'is_active' => true]);
        }
        $this->assertDatabaseCount('plan_solutions', 0);
        $this->assertDatabaseCount('subscription_solutions', 0);
    }

    public function test_initializer_command_rejects_nonlocal_environments_and_remote_connections(): void
    {
        $this->artisan('commercial:initialize-local')->assertFailed();
        $originalDefault = config('database.default');
        $originalPgsql = config('database.connections.pgsql');
        try {
            $this->app->instance('env', 'local');
            config(['database.default' => 'pgsql', 'database.connections.pgsql.host' => 'remote.example', 'database.connections.pgsql.database' => 'acerca_dev']);
            $this->artisan('commercial:initialize-local')->assertFailed();
        } finally {
            config(['database.default' => $originalDefault, 'database.connections.pgsql' => $originalPgsql]);
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('commercial_solutions', 0);
    }

    public function test_incomplete_plan_is_saved_but_cannot_create_subscription_or_replace_current(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $previous = $this->a->currentSubscription;
        $this->post(route('admin.subscriptions.store', $this->a), ['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => '2026-10-05'])
            ->assertSessionHasErrors('plan_id');
        $this->assertSame(1, $this->a->subscriptions()->count());
        $this->assertTrue($previous->fresh()->is_current);
        $this->get('/admin/plans')->assertOk()->assertSee('Completa las soluciones antes de contratar este plan.');
        $this->configurePlan();
        $this->post(route('admin.subscriptions.store', $this->a), ['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => '2026-10-05'])->assertSessionHasNoErrors();
        $contract = $this->a->currentSubscription()->firstOrFail();
        $this->assertNotNull($contract->commercial_terms_confirmed_at);
        $this->assertSame(auth()->id(), $contract->commercial_terms_confirmed_by);
        $this->assertSame(config('acerca.timezone'), $contract->usage_timezone);
        $this->assertCount(1, $contract->solutions);
    }

    public function test_known_capability_derives_slug_and_custom_key_does_not_create_functionality(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $base = ['name' => 'Agenda de negocio', 'commercial_layer' => 'conversion', 'is_active' => 1];
        $this->post('/admin/commercial-solutions', $base + ['capability' => 'appointments', 'slug' => 'spoofed'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('commercial_solutions', ['name' => 'Agenda de negocio', 'slug' => 'appointments']);
        $this->post('/admin/commercial-solutions', $base + ['capability' => 'custom', 'slug' => 'experimental'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('commercial_solutions', ['slug' => 'experimental']);
        $this->post('/admin/commercial-solutions', $base + ['capability' => 'unknown'])->assertSessionHasErrors('capability');
        $this->post('/admin/commercial-solutions', $base + ['capability' => 'custom'])->assertSessionHasErrors('slug');
        $this->get('/admin/commercial-solutions')->assertOk()->assertSee('Función del sistema')->assertSee('Clave interna')->assertDontSee('Identificador');
    }

    public function test_onboarding_uses_contract_snapshot_not_current_plan_or_catalog_name(): void
    {
        $this->configurePlan();
        app(BillingService::class)->subscribe($this->a, ['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => '2026-10-05']);
        $this->plan->solutions()->delete();
        CommercialSolution::where('slug', 'menu')->firstOrFail()->update(['name' => 'Nombre nuevo', 'is_active' => false]);
        $progress = app(OnboardingProgressService::class)->forOrganization($this->a->fresh());
        $this->assertSame(['menu'], $progress['modules']);
        $this->assertSame('Menú digital', $progress['solution_names']['menu']);
        $this->assertSame([], app(OnboardingProgressService::class)->forOrganization($this->b->fresh())['modules']);
        $this->assertFalse(Schema::hasColumn('organizations', 'setup_modules'));
    }

    public function test_smart_links_has_its_own_checks_and_leads_does_not_require_real_prospects(): void
    {
        $this->contractSolutions(['smart-links', 'leads']);
        $this->a->leads()->delete();
        $this->mock(AgendaSetupService::class, fn ($mock) => $mock->shouldNotReceive('status'));
        $service = app(OnboardingProgressService::class);
        $progress = $service->forOrganization($this->a->fresh());
        $this->assertTrue($progress['steps']['configuration']['done']);
        $this->assertArrayHasKey('leads', $service->verificationLabels($this->a->fresh()));
        $this->ra['smart-links']->update(['is_active' => false]);
        $this->assertFalse($service->forOrganization($this->a->fresh())['steps']['configuration']['done']);
    }

    public function test_unknown_solution_never_falls_back_to_agenda(): void
    {
        $this->contractSolutions(['unknown-capability']);
        $this->mock(AgendaSetupService::class, fn ($mock) => $mock->shouldNotReceive('status'));
        $progress = app(OnboardingProgressService::class)->forOrganization($this->a->fresh());
        $this->assertSame(['unknown-capability'], $progress['modules']);
        $this->assertFalse($progress['steps']['configuration']['done']);
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get(route('admin.organizations.show', $this->a))->assertOk()->assertSee('comprobación de configuración específica');
    }

    public function test_verifications_from_another_contract_are_not_reused(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->contractSolutions(['reviews']);
        $this->put(route('admin.clients.setup.verify', $this->a), ['checks' => ['login', 'reviews_link', 'reviews_qr', 'reviews_nfc']])->assertSessionHasNoErrors();
        $service = app(OnboardingProgressService::class);
        $this->assertTrue($service->forOrganization($this->a->fresh())['steps']['verification']['done']);
        $this->configurePlan();
        app(BillingService::class)->subscribe($this->a, ['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => '2026-10-05']);
        $this->assertSame([], $service->verifications($this->a->fresh()));
        $this->assertFalse($service->forOrganization($this->a->fresh())['steps']['verification']['done']);
    }

    public function test_legacy_routes_are_removed_and_customer_cannot_edit_contractual_requirements(): void
    {
        foreach (['edit', 'review', 'confirm'] as $action) {
            $this->assertFalse(Route::has('admin.clients.commercial.'.$action));
        }
        $this->assertFalse(Route::has('admin.clients.setup.modules'));
        $this->actingAs($this->client);
        $this->put(route('admin.clients.setup.verify', $this->a), ['checks' => ['login']])->assertForbidden();
        $this->get(route('admin.organizations.show', $this->a))->assertOk()->assertDontSee('Revisar condiciones comerciales');
    }
}
