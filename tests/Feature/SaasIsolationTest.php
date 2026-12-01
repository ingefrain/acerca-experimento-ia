<?php

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use App\Models\Lead;
use App\Models\User;
use App\Services\CommercialCapabilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class SaasIsolationTest extends TestCase
{
    use CreatesSaas { setUp as private setUpSaas; }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpSaas();
        // Isolation tests exercise resources included in both tenants' contracts.
        foreach ([$this->a, $this->b] as $organization) {
            $this->contractSolutions(array_keys(CommercialCapabilities::CATALOG), $organization);
        }
    }

    public function test_clients_only_list_and_open_the_active_organizations_resources(): void
    {
        Lead::create(['name' => 'CORPORATIVO', 'phone' => '5500000000', 'interested_service' => 'menu', 'source' => 'website']);
        $this->actingAs($this->client);
        foreach ($this->ra as $prefix => $resource) {
            $index = $this->get('/admin/'.$prefix);
            if ($prefix === 'menus') $index->assertRedirect(route('admin.menus.show', $resource));
            else $index->assertOk()->assertSee('AAA')->assertDontSee('BBB')->assertDontSee('CORPORATIVO');
            $this->get('/admin/'.$prefix.'/'.$resource->id)->assertOk()->assertSee('AAA')->assertDontSee('BBB');
            $this->get('/admin/'.$prefix.'/'.$this->rb[$prefix]->id)->assertNotFound();
        }
        $this->get('/admin/organizations/'.$this->b->id)->assertNotFound();
        $this->get('/admin/organizations')->assertOk()->assertDontSee('Negocio B');
    }

    public function test_foreign_resource_mutations_are_rejected_before_validation(): void
    {
        $this->actingAs($this->client);
        foreach (['smart-links', 'microsites', 'menus', 'services', 'staff'] as $prefix) {
            $this->put('/admin/'.$prefix.'/'.$this->rb[$prefix]->id, [])->assertNotFound();
            $this->get('/admin/'.$prefix.'/'.$this->rb[$prefix]->id.'/edit')->assertNotFound();
        }
        $this->patch('/admin/leads/'.$this->rb['leads']->id.'/status', ['status' => 'closed'])->assertNotFound();
        $this->patch('/admin/appointments/'.$this->rb['appointments']->id.'/status', ['status' => 'cancelled'])->assertNotFound();
        $this->post('/admin/smart-links/'.$this->rb['smart-links']->id.'/duplicate')->assertNotFound();
        $this->post('/admin/smart-links/'.$this->rb['smart-links']->id.'/toggle')->assertNotFound();
        $this->get('/admin/smart-links/'.$this->rb['smart-links']->id.'/qr.png')->assertNotFound();
        $this->get('/admin/smart-links/'.$this->rb['smart-links']->id.'/qr/download')->assertNotFound();
        $this->assertSame('pending', $this->rb['appointments']->fresh()->status);
    }

    public function test_forged_form_organization_and_related_ids_cannot_cross_tenants(): void
    {
        $branch = $this->b->branches()->create(['name' => 'Sucursal secreta', 'slug' => 'secreta']);
        $this->actingAs($this->client);
        $this->post('/admin/smart-links', $this->linkFields(['organization_id' => $this->b->id, 'code' => 'NEW']))->assertForbidden();
        $this->put('/admin/smart-links/'.$this->ra['smart-links']->id, $this->linkFields(['organization_id' => $this->b->id]))->assertForbidden();
        $this->put('/admin/smart-links/'.$this->ra['smart-links']->id, $this->linkFields(['branch_id' => $branch->id]))->assertSessionHasErrors('branch_id');
        $this->post('/admin/services', ['organization_id' => $this->a->id, 'name' => 'Otro', 'duration_minutes' => 30, 'is_active' => 1, 'assigned_ids' => [$this->rb['staff']->id]])->assertSessionHasErrors('assigned_ids.0');
        foreach (['smart-links', 'microsites', 'menus', 'services', 'staff'] as $prefix) {
            $this->get('/admin/'.$prefix.'/create')->assertOk()->assertDontSee('Negocio B')->assertDontSee('Sucursal secreta')->assertDontSee('BBB');
        }
        $this->assertSame($this->a->id, $this->ra['smart-links']->fresh()->organization_id);
    }

    public function test_nested_menu_microsite_and_schedule_ids_are_scoped(): void
    {
        $category = $this->rb['menus']->categories()->create(['name' => 'Categoría ajena']);
        $item = $category->items()->create(['name' => 'Producto ajeno']);
        $link = $this->rb['microsites']->links()->create(['type' => 'url', 'label' => 'Link ajeno', 'url' => 'https://example.com']);
        $hour = $this->rb['staff']->workingHours()->create(['organization_id' => $this->b->id, 'day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '17:00']);
        $block = $this->rb['staff']->scheduleBlocks()->create(['organization_id' => $this->b->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);
        $this->actingAs($this->client);
        $this->put(route('admin.menus.categories.update', [$this->ra['menus'], $category]), [])->assertNotFound();
        $this->put(route('admin.menus.items.update', [$this->ra['menus'], $category, $item]), [])->assertNotFound();
        $this->post(route('admin.microsites.links.toggle', [$this->ra['microsites'], $link]))->assertNotFound();
        $this->delete(route('admin.staff.hours.destroy', [$this->ra['staff'], $hour]))->assertNotFound();
        $this->delete(route('admin.staff.blocks.destroy', [$this->ra['staff'], $block]))->assertNotFound();
        $this->assertDatabaseHas('menu_items', ['id' => $item->id]);
    }

    public function test_menu_media_drafts_are_scoped_to_the_menu_organization(): void
    {
        $foreignDraft = $this->rb['menus']->mediaVersions()->create(['mode' => 'images', 'status' => 'draft', 'created_by' => $this->client->id]);
        $this->actingAs($this->client);
        $this->get(route('admin.menus.media.preview-image', [$this->ra['menus'], $foreignDraft, 1]))->assertNotFound();
        $this->post(route('admin.menus.media.drafts.store', $this->rb['menus']), ['mode' => 'images'])->assertNotFound();
    }

    public function test_admin_and_editor_operate_own_content_but_editor_cannot_manage_users_or_business(): void
    {
        $this->actingAs($this->client);
        $this->put(route('admin.smart-links.update', $this->ra['smart-links']), $this->linkFields())->assertSessionHasNoErrors();
        $this->get(route('admin.members.index', $this->a))->assertOk();
        $this->role('organization_editor');
        $this->post(route('admin.smart-links.toggle', $this->ra['smart-links']))->assertRedirect();
        $this->patch(route('admin.leads.status', $this->ra['leads']), ['status' => 'closed'])->assertRedirect();
        $this->patch(route('admin.appointments.status', $this->ra['appointments']), ['status' => 'confirmed'])->assertRedirect();
        $this->get(route('admin.members.index', $this->a))->assertForbidden();
        $this->put(route('admin.organizations.update', $this->a), [])->assertForbidden();
        $this->get('/admin/organizations/create')->assertForbidden();
    }

    public function test_viewer_has_no_write_routes_or_mutation_buttons(): void
    {
        $this->role('organization_viewer');
        $this->actingAs($this->client);
        foreach (['smart-links', 'microsites', 'menus', 'services', 'staff'] as $prefix) {
            $resource = $this->ra[$prefix];
            $index = $this->get('/admin/'.$prefix);
            if ($prefix === 'menus') $index->assertRedirect(route('admin.menus.show', $resource));
            else $index->assertOk()->assertDontSee('/admin/'.$prefix.'/create');
            $this->get('/admin/'.$prefix.'/'.$resource->id)->assertOk()->assertDontSee('/admin/'.$prefix.'/'.$resource->id.'/edit');
            $this->get('/admin/'.$prefix.'/create')->assertForbidden();
            $this->get('/admin/'.$prefix.'/'.$resource->id.'/edit')->assertForbidden();
            $this->post('/admin/'.$prefix, [])->assertForbidden();
            $this->put('/admin/'.$prefix.'/'.$resource->id, [])->assertForbidden();
        }
        $this->post(route('admin.smart-links.duplicate', $this->ra['smart-links']))->assertForbidden();
        $this->post(route('admin.smart-links.toggle', $this->ra['smart-links']))->assertForbidden();
        $this->get(route('admin.smart-links.show', $this->ra['smart-links']))->assertDontSee('Duplicar')->assertDontSee('Desactivar');
        $this->patch(route('admin.appointments.status', $this->ra['appointments']), ['status' => 'cancelled'])->assertForbidden();
        $this->patch(route('admin.leads.status', $this->ra['leads']), ['status' => 'closed'])->assertForbidden();
    }

    public function test_microsite_creation_and_edit_controls_match_role_including_empty_state(): void
    {
        $this->actingAs($this->client);
        foreach (['organization_admin', 'organization_editor'] as $role) {
            $this->role($role);
            $this->get('/admin/microsites')->assertOk()->assertSee('Nuevo micrositio')->assertSee('Nueva ficha de producto')
                ->assertSee(route('admin.microsites.edit', $this->ra['microsites']));
            $this->get(route('admin.microsites.show', $this->ra['microsites']))->assertOk()->assertSee('Editar micrositio')->assertSee('Agregar link');
        }
        $this->role('organization_viewer');
        $this->get(route('admin.microsites.show', $this->ra['microsites']))->assertOk()->assertDontSee('Editar micrositio')->assertDontSee('Agregar link')->assertDontSee('Guardar link');
        $this->ra['microsites']->delete();
        $this->get('/admin/microsites')->assertOk()->assertSee('No hay micrositios todavía')->assertDontSee('/admin/microsites/create');
        $this->role('organization_editor');
        $this->contractSolutions(['product-sheets']);
        $this->get('/admin/microsites')->assertOk()->assertSee('Nueva ficha de producto')->assertDontSee('Nuevo micrositio')->assertDontSee('Crear micrositio');
    }

    public function test_client_dashboard_counts_and_calendar_do_not_leak_other_organizations(): void
    {
        foreach ([$this->a, $this->b, $this->b] as $org) {
            AnalyticsEvent::create(['organization_id' => $org->id, 'smart_link_id' => ($org->id === $this->a->id ? $this->ra : $this->rb)['smart-links']->id, 'source' => 'nfc']);
        }
        $this->actingAs($this->client);
        $this->get('/admin/dashboard')->assertOk()->assertDontSee('Ingresos del mes')->assertDontSee('Cobranza')->assertDontSee('Negocio B')
            ->assertViewHas('agenda', fn ($agenda) => $agenda['todayCount'] === 1
                && $agenda['appointments']->total() === 1 && $agenda['upcoming']->every(fn ($item) => $item->organization_id === $this->a->id))
            ->assertViewHas('recentLeads', fn ($items) => $items->count() === 1 && $items->first()->organization_id === $this->a->id)
            ->assertViewHas('smartLinkCount', 1);
        $this->get('/admin/appointments/calendar?week=2026-10-05')->assertOk()->assertSee('AAA')->assertDontSee('BBB');
        $this->get('/admin/my-subscription')->assertOk()->assertDontSee('SECRETO INTERNO');
        foreach (['billing', 'plans', 'clients'] as $route) {
            $this->get('/admin/'.$route)->assertForbidden();
        }
    }

    public function test_context_switch_checks_membership_and_role_each_request(): void
    {
        $this->actingAs($this->client);
        $this->post('/admin/context', ['organization_id' => $this->b->id])->assertNotFound();
        $this->b->users()->attach($this->client, ['role' => 'organization_viewer', 'is_active' => true]);
        $this->post('/admin/context', ['organization_id' => $this->b->id])->assertRedirect(route('admin.dashboard'));
        $this->get('/admin/smart-links')->assertOk()->assertSee('BBB')->assertDontSee('AAA');
        $this->get(route('admin.smart-links.show', $this->ra['smart-links']))->assertNotFound();
        $this->post(route('admin.smart-links.toggle', $this->rb['smart-links']))->assertForbidden();
        $this->b->users()->updateExistingPivot($this->client->id, ['is_active' => false]);
        $this->get('/admin/smart-links')->assertOk()->assertSee('AAA')->assertDontSee('BBB');
        $this->post('/admin/context', ['organization_id' => $this->b->id])->assertNotFound();
    }

    public function test_second_client_is_isolated_and_empty_get_filters_keep_tenant_scope(): void
    {
        $userB = User::factory()->create();
        $this->b->users()->attach($userB, ['role' => 'organization_admin', 'is_active' => true]);
        $this->actingAs($userB);
        $this->get('/admin/smart-links?organization_id=&name=BBB')->assertOk()->assertSee('BBB')->assertDontSee('AAA');
        foreach ($this->ra as $prefix => $resource) {
            $this->get('/admin/'.$prefix.'/'.$resource->id)->assertNotFound();
        }
        $this->get('/admin/smart-links?organization_id='.$this->a->id)->assertForbidden();
        $this->get('/admin/smart-links?organization_id[]=1')->assertForbidden();
        $this->post('/admin/smart-links', $this->linkFields(['organization_id' => '']))->assertForbidden();
    }

    public function test_session_tampering_no_membership_and_inactive_user_fail_closed(): void
    {
        $this->actingAs($this->client)->withSession(['organization_id' => $this->b->id]);
        $this->get('/admin/smart-links')->assertOk()->assertSee('AAA')->assertDontSee('BBB');
        $this->a->users()->detach($this->client);
        $this->get('/admin/dashboard')->assertForbidden();
        $this->client->forceFill(['is_active' => false])->save();
        $this->get('/admin/dashboard')->assertRedirect('/login');
        $this->post('/login', ['email' => $this->client->email, 'password' => 'password'])->assertSessionHasErrors('email');
    }

    public function test_super_admin_can_read_and_operate_all_organizations_without_context(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        foreach ($this->rb as $prefix => $resource) {
            $this->get('/admin/'.$prefix.'/'.$resource->id)->assertOk();
        }
        $this->post(route('admin.smart-links.toggle', $this->rb['smart-links']))->assertRedirect();
        foreach (['clients', 'billing', 'plans', 'dashboard'] as $url) {
            $this->get('/admin/'.$url)->assertOk();
        }
        $this->get(route('admin.organizations.show', $this->b))->assertOk()->assertSee('SECRETO INTERNO');
    }

    public function test_global_code_generation_and_shared_image_cleanup_are_safe_across_tenants(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('microsites/shared.png', 'demo');
        $this->ra['smart-links']->update(['code' => 'A0001']);
        $this->rb['smart-links']->update(['code' => 'A9999']);
        foreach (['ra', 'rb'] as $key) {
            $this->{$key}['microsites']->update(['logo_path' => 'microsites/shared.png']);
        }
        $this->actingAs($this->client);
        $this->get('/admin/smart-links/next-code')->assertOk()->assertJson(['code' => 'A10000']);
        $micro = $this->ra['microsites'];
        $this->put(route('admin.microsites.update', $micro), ['organization_id' => $this->a->id, 'slug' => $micro->slug, 'title' => 'AAA', 'is_active' => 1, 'remove_logo' => 1])->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists('microsites/shared.png');
        $this->get('/c/bbb')->assertOk()->assertSee('BBB');
        $this->get('/admin/smart-links')->assertOk()->assertDontSee('BBB');
    }
}
