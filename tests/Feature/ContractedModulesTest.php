<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\BillingService;
use App\Services\CommercialCatalogInitializer;
use App\Services\PrelaunchPlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContractedModulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(CommercialCatalogInitializer::class)->initialize();
        app(PrelaunchPlanCatalog::class)->create();
    }

    private function business(string $slug, string $plan): Organization
    {
        $organization = Organization::create(['name' => $slug, 'slug' => $slug]);
        app(BillingService::class)->subscribe($organization, ['plan_id' => Plan::where('slug', $plan)->firstOrFail()->id,
            'status' => 'active', 'starts_at' => now()->subDay()->toDateString()]);

        return $organization;
    }

    private function client(Organization $organization, string $role = 'organization_admin'): User
    {
        $user = User::factory()->create();
        $organization->users()->attach($user, ['role' => $role, 'is_active' => true]);
        $this->actingAs($user);

        return $user;
    }

    public function test_operation_sidebar_is_alphabetical_with_existing_module_gates(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $html = $this->get('/admin/dashboard')->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $links = (new \DOMXPath($dom))->query('//nav[contains(@class,"side-nav")]//a');
        $labels = [];
        foreach ($links as $link) {
            $label = trim($link->textContent);
            if (in_array($label, ['Agenda', 'Fidelización', 'Leads', 'Menús', 'Micrositios', 'Smart Links'], true)) {
                $labels[] = $label;
            }
        }
        $this->assertSame(['Agenda', 'Fidelización', 'Leads', 'Menús', 'Micrositios', 'Smart Links'], $labels);
    }

    public static function plans(): array
    {
        return [
            ['presencia', ['smart-links', 'microsites']],
            ['menu-esencial', ['menus']], ['menu-negocio', ['menus']],
            ['agenda', ['appointments', 'services', 'staff']],
            ['conversion', ['menus', 'appointments', 'services', 'staff', 'leads']],
            ['pro', ['smart-links', 'microsites', 'menus', 'appointments', 'services', 'staff', 'leads']],
        ];
    }

    #[DataProvider('plans')]
    public function test_navigation_dashboard_and_direct_access_follow_the_contract(string $plan, array $allowed): void
    {
        $org = $this->business('synthetic', $plan);
        $this->client($org);
        $dashboard = $this->get('/admin/dashboard')->assertOk();
        foreach (['smart-links', 'microsites', 'menus', 'appointments', 'services', 'staff', 'leads'] as $module) {
            $url = route('admin.'.$module.'.index');
            if (in_array($module, $allowed, true)) {
                $this->get($url)->assertOk();
                if (! in_array($module, ['services', 'staff'], true)) {
                    $dashboard->assertSee($url);
                }
            } else {
                $dashboard->assertDontSee($url);
                $this->get($url)->assertForbidden();
                if (! in_array($module, ['leads', 'appointments'], true)) {
                    $this->post('/admin/'.$module, [])->assertForbidden();
                }
            }
        }
        $business = $this->get('/admin/my-business')->assertOk();
        if (in_array('appointments', $allowed, true)) {
            $this->get('/admin/appointments/setup')->assertOk();
            $this->get('/admin/appointments/calendar')->assertOk();
            $business->assertSee(route('booking.show', $org->slug));
        } else {
            $this->get('/admin/appointments/setup')->assertForbidden();
            $this->put('/admin/appointments/setup/confirmation', [])->assertForbidden();
            $this->get('/admin/appointments/calendar')->assertForbidden();
            $business->assertDontSee(route('booking.show', $org->slug));
        }
    }

    public function test_context_switch_uses_each_organizations_contract_and_catalog_edits_do_not_change_it(): void
    {
        $first = $this->business('first', 'agenda');
        $second = $this->business('second', 'menu-esencial');
        $user = $this->client($first);
        $second->users()->attach($user, ['role' => 'organization_admin', 'is_active' => true]);
        Plan::where('slug', 'agenda')->firstOrFail()->solutions()->delete();
        $this->get('/admin/appointments')->assertOk();
        $this->get('/admin/menus')->assertForbidden();
        $this->post('/admin/context', ['organization_id' => $second->id])->assertRedirect();
        $this->get('/admin/menus')->assertOk();
        $this->get('/admin/appointments')->assertForbidden();
        $this->get('/admin/appointments?organization_id='.$first->id)->assertForbidden();
    }

    public function test_missing_or_unconfirmed_contract_does_not_expose_modules_and_internal_admin_keeps_access(): void
    {
        $org = Organization::create(['name' => 'Empty', 'slug' => 'empty']);
        $this->client($org);
        $this->get('/admin/dashboard')->assertOk()->assertDontSee(route('admin.menus.index'));
        $this->get('/admin/menus')->assertForbidden();
        $this->get('/admin/account')->assertOk();
        $this->get('/admin/my-subscription')->assertOk();
        $contract = app(BillingService::class)->subscribe($org, ['plan_id' => Plan::where('slug', 'pro')->firstOrFail()->id, 'status' => 'active', 'starts_at' => now()->subDay()->toDateString()]);
        $contract->forceFill(['commercial_terms_confirmed_at' => null])->save();
        $this->get('/admin/menus')->assertOk()->assertDontSee('data-initial-menu-form', false);
        $this->get('/admin/menus/create')->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get('/admin/menus')->assertOk();
        $this->get('/admin/appointments/setup')->assertOk();
    }

    public function test_viewer_and_expired_contract_keep_existing_write_restrictions(): void
    {
        $org = $this->business('viewer', 'menu-esencial');
        $user = $this->client($org, 'organization_viewer');
        $this->get('/admin/menus')->assertOk();
        $this->get('/admin/menus/create')->assertForbidden();
        $org->users()->updateExistingPivot($user->id, ['role' => 'organization_admin']);
        $org->currentSubscription()->firstOrFail()->update(['status' => 'expired']);
        $this->get('/admin/menus')->assertOk();
        $this->get('/admin/menus/create')->assertForbidden();
        $this->get('/admin/microsites')->assertForbidden();
    }
}
