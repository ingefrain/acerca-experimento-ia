<?php

namespace Tests\Postgres;

use App\Http\Controllers\SmartLinkController;
use App\Models\CommercialSolution;
use App\Models\LegalDocument;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltySelfServicePortal;
use App\Models\LoyaltyVisit;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\CommercialCapabilities;
use App\Tenancy\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;
use Tests\Support\LoyaltyRequestPostgresEnvironment;

class LoyaltySelfServicePortalTest extends TestCase
{
    private string $schema;

    private Organization $org;

    private LoyaltyCustomer $customer;

    private User $user;

    private LoyaltySelfServicePortal $portal;

    private LegalDocument $notice;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow();
        LoyaltyRequestPostgresEnvironment::boot();
        $this->schema = 'loyalty_requests_test_'.bin2hex(random_bytes(6));
        DB::statement('CREATE SCHEMA "'.$this->schema.'"');
        config(['database.connections.pgsql.search_path' => $this->schema]);
        DB::purge('pgsql');
        self::assertSame($this->schema, DB::selectOne('SELECT current_schema() AS name')->name);
        self::assertSame(0, Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]));
        $this->org = Organization::create(['name' => 'Fixture', 'slug' => 'fixture']);
        $plan = Plan::create(['name' => 'Fixture', 'slug' => 'fixture', 'price' => 99, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $solution = CommercialSolution::create(['slug' => 'loyalty'] + CommercialCapabilities::CATALOG['loyalty']);
        $subscription = $this->org->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active',
            'starts_at' => now()->subDay(), 'renews_at' => now()->addMonth(), 'amount' => 99, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $subscription->forceFill(['commercial_terms_confirmed_at' => now()])->save();
        $subscription->solutions()->create(['commercial_solution_id' => $solution->id,
            'solution_name_snapshot' => $solution->name, 'limits' => ['active_customers' => 500]]);
        $this->user = User::factory()->create();
        $this->org->users()->attach($this->user, ['role' => 'organization_editor', 'is_active' => true]);
        $this->customer = LoyaltyCustomer::create(['organization_id' => $this->org->id, 'name' => 'Ana', 'phone_normalized' => '3312345678']);
        $program = LoyaltyProgram::create(['organization_id' => $this->org->id, 'visits_required' => 2]);
        $program->milestones()->create(['organization_id' => $this->org->id, 'position' => 2, 'description' => 'Premio original']);
        $this->portal = LoyaltySelfServicePortal::create(['organization_id' => $this->org->id, 'is_enabled' => true]);
        $this->notice = LegalDocument::create(['organization_id' => $this->org->id,
            'scope_key' => 'organization:'.$this->org->id, 'type' => 'privacy_notice', 'title' => 'Aviso ficticio',
            'version' => 1, 'content' => 'Aviso de prueba sin datos reales.', 'effective_at' => now()->subDay(),
            'status' => 'published', 'published_at' => now(), 'responsible_name' => 'Responsable ficticio',
            'privacy_email' => 'privacy@example.test', 'delivery_mode' => 'internal', 'created_by' => $this->user->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        app(OrganizationContext::class)->clear();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        // Only this test's newly-created schema; never public or pre-existing data.
        if (isset($this->schema) && preg_match('/\Aloyalty_requests_test_[a-f0-9]{12}\z/', $this->schema)) {
            self::assertSame('acerca_loyalty_dev', DB::selectOne('SELECT current_database() AS db')->db);
            DB::statement('DROP SCHEMA "'.$this->schema.'" CASCADE');
        }
        DB::purge('pgsql');
        HandleExceptions::flushState($this);
        parent::tearDown();
    }

    public function test_new_customer_portal_is_prepared_automatically_but_requires_privacy_for_public_access(): void
    {
        $this->portal->delete();
        DB::table('legal_documents')->where('id', $this->notice->id)->update(['status' => 'draft']);
        $access = app(\App\Services\LoyaltySelfServiceAccess::class);
        $before = DB::table('subscriptions')->get()->toJson();
        $prepared = $access->enable($this->org);
        self::assertTrue($prepared->is_enabled);
        self::assertNull($access->available($prepared->code));
        self::assertSame(1, LoyaltySelfServicePortal::count());
        DB::table('legal_documents')->where('id', $this->notice->id)->update(['status' => 'published']);
        $portal = $access->enable($this->org);
        self::assertTrue($portal->is_enabled);
        self::assertSame($portal->code, $access->enable($this->org)->code);
        self::assertSame(1, LoyaltySelfServicePortal::count());
        self::assertNotNull($access->available($portal->code));
        self::assertSame($before, DB::table('subscriptions')->get()->toJson());
        self::assertSame(0, DB::table('loyalty_visits')->count());
        self::assertSame(0, DB::table('loyalty_rewards')->count());
        self::assertSame(1, LoyaltyCustomer::count());
        $checks = app(\App\Services\OnboardingProgressService::class)->forOrganization($this->org)['configuration']['loyalty'];
        self::assertFalse(collect($checks)->contains('done', false));
        $portal->update(['is_enabled' => false]);
        $checks = app(\App\Services\OnboardingProgressService::class)->forOrganization($this->org)['configuration']['loyalty'];
        self::assertTrue(collect($checks)->contains('done', false));
    }

    public function test_portal_activation_blocks_inactive_business(): void
    {
        $this->portal->delete();
        $this->org->update(['is_active' => false]);
        self::assertNull(app(\App\Services\LoyaltySelfServiceAccess::class)->enable($this->org));
        self::assertSame(0, LoyaltySelfServicePortal::count());
    }

    public function test_configuration_explains_pending_steps_and_protects_activation(): void
    {
        $this->portal->delete();
        $context = app(OrganizationContext::class);
        $context->enabled = true;
        $context->organization = $this->org;
        $context->user = $this->user;
        $context->role = 'organization_admin';
        app('auth')->setUser($this->user);
        $request = Request::create('/admin/loyalty/configuration', 'GET');
        $request->setUserResolver(fn () => $this->user);
        $route = app('router')->getRoutes()->getByName('admin.loyalty.configuration');
        $request->setRouteResolver(fn () => $route);
        app()->instance('request', $request);
        app('router')->getRoutes()->match($request);
        app('router')->dispatchToRoute($request);
        $controller = app(\App\Http\Controllers\Admin\LoyaltyController::class);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $html = $controller->configuration($request)->render();
        self::assertStringNotContainsString('Habilitar autoservicio', $html);
        self::assertTrue(LoyaltySelfServicePortal::first()->is_enabled);
        $stableCode = LoyaltySelfServicePortal::first()->code;
        $controller->configuration($request);
        self::assertSame($stableCode, LoyaltySelfServicePortal::first()->code);
        self::assertStringContainsString('Crear o revisar aviso de privacidad', $html);
        self::assertStringContainsString('/organizations/'.$this->org->id.'/privacy', $html);
        $progress = app(\App\Services\OnboardingProgressService::class)->forOrganization($this->org);
        $html = view('components.admin.setup-progress', ['progress' => $progress])->render();
        self::assertStringContainsString('Qué falta para completar', $html);
        self::assertStringNotContainsString('Ingresar a Configuración de Fidelización', $html);
        $context->role = 'organization_viewer';
        try {
            LoyaltySelfServicePortal::query()->delete();
            $controller->configuration($request);
            self::fail('Viewer cannot enable portal');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            self::assertSame(0, LoyaltySelfServicePortal::count());
        }
    }

    public function test_automatic_enable_requires_commercial_coverage_and_keeps_other_portals_unchanged(): void
    {
        $this->portal->delete();
        $other = Organization::create(['name' => 'Other', 'slug' => 'other-automatic']);
        $otherPortal = LoyaltySelfServicePortal::create(['organization_id' => $other->id]);
        $before = $otherPortal->fresh()->getAttributes();
        $service = app(\App\Services\LoyaltySelfServiceAccess::class);
        self::assertNull($service->enable($other));
        self::assertSame($before, $otherPortal->fresh()->getAttributes());
        $portal = $service->enable($this->org);
        self::assertTrue($portal->is_enabled);
        self::assertSame($before, $otherPortal->fresh()->getAttributes());
        $portal->update(['is_enabled' => false]);
        self::assertSame($portal->code, $service->enable($this->org)->code);
        self::assertTrue($portal->fresh()->is_enabled);
    }

    private function getPage(?string $code = null, array $query = [])
    {
        $request = Request::create('/fidelizacion/negocio/'.($code ?? $this->portal->code), 'GET', $query);

        return app(Kernel::class)->handle($request);
    }

    public function test_available_portal_shows_registration_without_creating_business_data(): void
    {
        $tables = ['loyalty_customers', 'loyalty_cards', 'loyalty_visits', 'loyalty_rewards', 'loyalty_visit_requests'];
        $before = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->get()->toJson()])->all();
        for ($i = 0; $i < 3; $i++) {
            $response = $this->getPage();
            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString('Fixture', $response->getContent());
            self::assertStringContainsString($this->notice->publicUrl(), $response->getContent());
            self::assertStringNotContainsString('3312345678', $response->getContent());
            self::assertStringContainsString('<form', $response->getContent());
            self::assertStringContainsString('name="privacy_accepted" value="1" required', $response->getContent());
            self::assertStringContainsString('data-cookie-ready="false"', $response->getContent());
            self::assertStringContainsString('target="_blank"', $response->getContent());
            self::assertSame(0, DB::table('loyalty_consumer_devices')->count());
            self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            self::assertSame('noindex, nofollow, noarchive', $response->headers->get('X-Robots-Tag'));
            self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        }
        foreach ($tables as $table) {
            self::assertSame($before[$table], DB::table($table)->get()->toJson());
        }
    }

    public function test_all_unavailable_conditions_have_the_same_generic_response(): void
    {
        $missing = $this->getPage(str_repeat('a', 48));
        self::assertSame(404, $missing->getStatusCode());
        $subscription = $this->org->currentSubscription()->firstOrFail();
        foreach (['disabled', 'organization', 'suspended', 'unconfirmed', 'module', 'capacity', 'program', 'privacy', 'invalid_privacy', 'future_privacy', 'external_http'] as $condition) {
            DB::beginTransaction();
            try {
                match ($condition) {
                    'disabled' => $this->portal->update(['is_enabled' => false]),
                    'organization' => $this->org->update(['is_active' => false]),
                    'suspended' => $subscription->update(['status' => 'suspended']),
                    'unconfirmed' => DB::table('subscriptions')->where('id', $subscription->id)->update(['commercial_terms_confirmed_at' => null]),
                    'module' => DB::table('subscription_solutions')->where('subscription_id', $subscription->id)->delete(),
                    'capacity' => DB::table('subscription_solutions')->where('subscription_id', $subscription->id)->update(['limits' => '{}']),
                    'program' => DB::table('loyalty_milestones')->delete() && DB::table('loyalty_programs')->delete(),
                    'privacy' => DB::table('legal_documents')->where('id', $this->notice->id)->update(['status' => 'archived']),
                    'invalid_privacy' => DB::table('legal_documents')->where('id', $this->notice->id)->update(['privacy_email' => 'invalid']),
                    'future_privacy' => DB::table('legal_documents')->where('id', $this->notice->id)->update(['effective_at' => now()->addDay()]),
                    'external_http' => DB::table('legal_documents')->where('id', $this->notice->id)->update(['delivery_mode' => 'external', 'external_url' => 'http://example.test/privacy']),
                };
                $response = $this->getPage();
                self::assertSame(404, $response->getStatusCode(), $condition);
                self::assertSame($missing->getContent(), $response->getContent(), $condition);
                self::assertStringNotContainsString('<form', $response->getContent());
            } finally {
                DB::rollBack();
                $this->org->refresh();
                $this->portal->refresh();
                $subscription->refresh();
            }
        }
        self::assertSame($missing->getContent(), $this->getPage('invalid')->getContent());
    }

    public function test_browser_ids_cannot_select_another_organization_or_customer(): void
    {
        $other = Organization::create(['name' => 'PRIVATE OTHER BUSINESS', 'slug' => 'private-other']);
        $portal = LoyaltySelfServicePortal::create(['organization_id' => $other->id]);
        $response = $this->getPage(null, ['organization_id' => $other->id, 'customer_id' => $this->customer->id]);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringNotContainsString($other->name, $response->getContent());
        self::assertStringNotContainsString($this->customer->name, $response->getContent());
        self::assertSame(404, $this->getPage($portal->code, ['organization_id' => $this->org->id])->getStatusCode());
    }

    public function test_codes_are_generated_stable_unique_and_disabled_by_default(): void
    {
        $other = Organization::create(['name' => 'Other', 'slug' => 'other']);
        $portal = LoyaltySelfServicePortal::create(['organization_id' => $other->id]);
        self::assertFalse($portal->is_enabled);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{48}\z/', $portal->code);
        self::assertNotSame($portal->code, $this->portal->code);
        $code = $portal->code;
        $portal->update(['is_enabled' => true]);
        self::assertSame($code, $portal->fresh()->code);
        try {
            DB::transaction(fn () => DB::table('loyalty_self_service_portals')->where('id', $portal->id)->update(['code' => $this->portal->code]));
            self::fail('Expected unique code constraint');
        } catch (QueryException $error) {
            self::assertSame('23505', $error->errorInfo[0]);
        }
        $this->expectException(ValidationException::class);
        $portal->forceFill(['code' => str_repeat('f', 48)])->save();
    }

    public function test_existing_public_card_and_smart_link_routes_are_preserved(): void
    {
        $token = bin2hex(random_bytes(32));
        $this->customer->forceFill(['public_token' => $token])->save();
        $response = app(Kernel::class)->handle(Request::create('/fidelizacion/'.$token));
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Ana', $response->getContent());
        $route = app('router')->getRoutes()->match(Request::create('/t/example'));
        self::assertSame(SmartLinkController::class, $route->getActionName());
        self::assertSame(404, $this->getPage($token)->getStatusCode());
        self::assertSame(405, app(Kernel::class)->handle(Request::create('/fidelizacion/negocio/'.$this->portal->code, 'POST'))->getStatusCode());
        self::assertSame(0, LoyaltyVisit::count());
    }
}
