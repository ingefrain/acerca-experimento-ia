<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SmartLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private function organization(): Organization
    {
        return Organization::create(['name' => 'Café', 'slug' => 'cafe']);
    }

    private function link(Organization $organization, string $code = 'A0001'): SmartLink
    {
        return SmartLink::create([
            'organization_id' => $organization->id,
            'code' => $code,
            'name' => 'Reseñas',
            'destination_type' => 'redirect',
            'destination_url' => 'https://www.google.com/',
        ]);
    }

    public function test_guests_cannot_access_admin_routes(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/admin/organizations')->assertRedirect('/login');
        $this->get('/admin/smart-links')->assertRedirect('/login');
    }

    public function test_valid_login_and_logout_work(): void
    {
        $user = User::factory()->superAdmin()->create(['password' => 'secret-password']);

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-password'])
            ->assertRedirect(route('admin.smart-links.index'));
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_organization_can_be_created(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->post('/admin/organizations', [
            'name' => 'Café Acerca', 'email' => 'hola@acerca.mx', 'is_active' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('organizations', ['slug' => 'cafe-acerca', 'email' => 'hola@acerca.mx']);
    }

    public function test_organization_can_be_edited(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $organization = $this->organization();

        $this->put(route('admin.organizations.update', $organization), [
            'name' => 'Café editado', 'is_active' => '0',
        ])->assertRedirect();

        $this->assertDatabaseHas('organizations', ['id' => $organization->id, 'name' => 'Café editado', 'is_active' => false]);
    }

    public function test_smart_link_can_be_created(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $organization = $this->organization();

        $this->post('/admin/smart-links', [
            'organization_id' => $organization->id, 'code' => 'A0001', 'name' => 'Reseñas',
            'destination_type' => 'redirect', 'destination_url' => 'https://www.google.com/', 'is_active' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('smart_links', ['code' => 'A0001', 'organization_id' => $organization->id]);
    }

    public function test_smart_link_can_be_edited(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $link = $this->link($this->organization());

        $this->put(route('admin.smart-links.update', $link), [
            'organization_id' => $link->organization_id, 'code' => 'A0001', 'name' => 'Nuevo nombre',
            'destination_type' => 'redirect', 'destination_url' => 'https://example.com/', 'is_active' => '0',
        ])->assertRedirect();

        $this->assertDatabaseHas('smart_links', ['id' => $link->id, 'name' => 'Nuevo nombre', 'is_active' => false]);
    }

    public function test_duplicate_code_is_rejected(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $organization = $this->organization();
        $this->link($organization);

        $this->post('/admin/smart-links', [
            'organization_id' => $organization->id, 'code' => 'A0001', 'name' => 'Duplicado',
            'destination_type' => 'redirect', 'destination_url' => 'https://example.com/', 'is_active' => '1',
        ])->assertSessionHasErrors('code');

        $this->assertDatabaseCount('smart_links', 1);
    }

    public function test_smart_link_detail_displays_visit_summary(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $link = $this->link($this->organization());
        $link->analyticsEvents()->create(['organization_id' => $link->organization_id, 'event_type' => 'visit', 'source' => 'qr']);

        $this->get(route('admin.smart-links.show', $link))->assertOk()->assertSee('Últimas 20 visitas')->assertSee('qr');
        $this->get(route('admin.smart-links.index'))->assertOk()->assertSee('A0001')->assertSee('Abrir NFC');
    }

    public function test_admin_forms_render(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $organization = $this->organization();
        $link = $this->link($organization);

        $this->get(route('admin.organizations.create'))->assertOk();
        $this->get(route('admin.organizations.edit', $organization))->assertOk();
        $this->get(route('admin.smart-links.create'))->assertOk();
        $this->get(route('admin.smart-links.edit', $link))->assertOk();
    }

    public function test_code_is_generated_automatically_and_manual_code_remains_available(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $organization = $this->organization();
        $this->link($organization, 'A0001');
        $this->link($organization, 'A0003');

        $this->get(route('admin.smart-links.next-code'))->assertOk()->assertJson(['code' => 'A0004']);
        $this->post(route('admin.smart-links.store'), [
            'organization_id' => $organization->id, 'name' => 'Automático',
            'destination_type' => 'redirect', 'destination_url' => 'https://example.com/', 'is_active' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('smart_links', ['code' => 'A0004', 'name' => 'Automático']);
    }

    public function test_filters_and_pagination_keep_query_parameters(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $organization = $this->organization();
        $other = Organization::create(['name' => 'Otra', 'slug' => 'otra']);
        $this->link($organization, 'A0001')->update(['name' => 'Campaña', 'is_active' => true]);
        $this->link($organization, 'A0002')->update(['name' => 'Campaña', 'is_active' => false]);
        $this->link($other, 'B0001')->update(['name' => 'Otro', 'is_active' => true]);

        $this->get(route('admin.smart-links.index', [
            'code' => 'a0001', 'name' => 'camp', 'organization_id' => $organization->id, 'is_active' => '1',
        ]))->assertOk()->assertSee('A0001')->assertDontSee('A0002')->assertDontSee('B0001');

        for ($number = 3; $number <= 22; $number++) {
            $this->link($organization, 'A'.str_pad((string) $number, 4, '0', STR_PAD_LEFT));
        }

        $response = $this->get(route('admin.smart-links.index', ['organization_id' => $organization->id]));
        $response->assertOk()->assertViewHas('links', fn ($links) => $links->count() === 20 && $links->total() === 22);
        $response->assertSee('organization_id='.$organization->id.'&amp;page=2', false);
    }

    public function test_toggle_changes_status_without_deleting_visits(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $link = $this->link($this->organization());

        $this->post(route('admin.smart-links.toggle', $link))->assertRedirect();
        $this->assertFalse($link->fresh()->is_active);
        $this->post(route('admin.smart-links.toggle', $link))->assertRedirect();
        $this->assertTrue($link->fresh()->is_active);
    }

    public function test_duplicate_gets_new_code_and_no_analytics(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $link = $this->link($this->organization());
        $link->analyticsEvents()->create(['organization_id' => $link->organization_id, 'source' => 'nfc']);

        $this->post(route('admin.smart-links.duplicate', $link))->assertRedirect();

        $copy = SmartLink::where('code', 'A0002')->firstOrFail();
        $this->assertSame('Reseñas copia', $copy->name);
        $this->assertSame($link->organization_id, $copy->organization_id);
        $this->assertSame($link->branch_id, $copy->branch_id);
        $this->assertSame($link->destination_url, $copy->destination_url);
        $this->assertSame($link->destination_type, $copy->destination_type);
        $this->assertSame(0, $copy->analyticsEvents()->count());
    }

    public function test_source_counts_and_public_urls_are_shown(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $link = $this->link($this->organization());
        foreach (['nfc', 'nfc', 'qr', null] as $source) {
            $link->analyticsEvents()->create(['organization_id' => $link->organization_id, 'source' => $source]);
        }

        $nfcUrl = url('/t/A0001').'?s=nfc';
        $qrUrl = url('/t/A0001').'?s=qr';
        $this->get(route('admin.smart-links.index'))
            ->assertOk()
            ->assertViewHas('links', fn ($links) => $links[0]->analytics_events_count === 4
                && $links[0]->nfc_visits_count === 2 && $links[0]->qr_visits_count === 1)
            ->assertSee($nfcUrl)->assertSee($qrUrl)
            ->assertSee('Copiar NFC')->assertSee('Copiar QR');
        $this->get(route('admin.smart-links.show', $link))
            ->assertOk()->assertViewHas('visitCount', 4)
            ->assertViewHas('nfcVisitCount', 2)->assertViewHas('qrVisitCount', 1)
            ->assertSee($nfcUrl)->assertSee($qrUrl);
    }
}
