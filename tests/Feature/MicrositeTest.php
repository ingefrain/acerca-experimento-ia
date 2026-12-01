<?php

namespace Tests\Feature;

use App\Models\Microsite;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MicrositeTest extends TestCase
{
    use RefreshDatabase;

    private function organization(): Organization
    {
        return Organization::create(['name' => 'Café Acerca', 'slug' => 'cafe-acerca']);
    }

    private function microsite(array $attributes = []): Microsite
    {
        return Microsite::create(array_merge([
            'organization_id' => $this->organization()->id,
            'slug' => 'cafe-acerca',
            'title' => 'Café Acerca',
            'description' => 'Café, conversación y buenos momentos',
        ], $attributes));
    }

    public function test_admin_requires_authentication(): void
    {
        $this->get('/admin/microsites')->assertRedirect('/login');
        $this->get('/admin/microsites/create')->assertRedirect('/login');
        $this->post('/admin/microsites', [])->assertRedirect('/login');
    }

    public function test_microsite_can_be_created(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $organization = $this->organization();

        $this->get('/admin/microsites/create')->assertOk();
        $this->post('/admin/microsites', [
            'organization_id' => $organization->id,
            'slug' => 'cafe', 'title' => 'Café',
            'description' => 'Descripción', 'primary_color' => '#7A3CFF',
            'secondary_color' => '#00B4FF', 'is_active' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('microsites', ['slug' => 'cafe', 'organization_id' => $organization->id]);
        $this->get('/admin/microsites')->assertOk()->assertSee('Café');
    }

    public function test_microsite_can_be_edited(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $microsite = $this->microsite();

        $this->get(route('admin.microsites.edit', $microsite))->assertOk();
        $this->put(route('admin.microsites.update', $microsite), [
            'organization_id' => $microsite->organization_id,
            'slug' => 'cafe-acerca', 'title' => 'Nuevo título', 'is_active' => '0',
        ])->assertRedirect();

        $this->assertDatabaseHas('microsites', ['id' => $microsite->id, 'title' => 'Nuevo título', 'is_active' => false]);
    }

    public function test_slug_must_be_unique(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $microsite = $this->microsite();

        $this->post('/admin/microsites', [
            'organization_id' => $microsite->organization_id,
            'slug' => 'cafe-acerca', 'title' => 'Otro', 'is_active' => '1',
        ])->assertSessionHasErrors('slug');
        $this->assertDatabaseCount('microsites', 1);
    }

    public function test_public_page_uses_active_links_in_order(): void
    {
        $microsite = $this->microsite(['primary_color' => '#123456', 'secondary_color' => '#ABCDEF']);
        $microsite->links()->create(['type' => 'url', 'label' => 'Segundo', 'url' => 'https://example.com/second', 'sort_order' => 20]);
        $microsite->links()->create(['type' => 'reviews', 'label' => 'Primero', 'url' => 'https://example.com/first', 'sort_order' => 10]);
        $microsite->links()->create(['type' => 'menu', 'label' => 'Oculto', 'url' => 'https://example.com/hidden', 'sort_order' => 0, 'is_active' => false]);

        $this->get('/c/cafe-acerca')->assertOk()
            ->assertSee('Café Acerca')->assertSee('Café, conversación y buenos momentos')
            ->assertSee('#123456')->assertSee('#ABCDEF')
            ->assertSeeInOrder(['Primero', 'Segundo'])->assertDontSee('Oculto');
    }

    public function test_missing_or_inactive_microsite_is_not_shown(): void
    {
        $this->get('/c/no-existe')->assertNotFound();
        $this->microsite(['is_active' => false]);
        $this->get('/c/cafe-acerca')->assertNotFound();
    }

    public function test_links_can_be_added_edited_reordered_and_toggled(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $microsite = $this->microsite();

        $this->post(route('admin.microsites.links.store', $microsite), [
            'type' => 'menu', 'label' => 'Ver menú', 'url' => 'https://example.com/menu',
            'sort_order' => '10', 'is_active' => '1',
        ])->assertRedirect();
        $link = $microsite->links()->firstOrFail();

        $this->put(route('admin.microsites.links.update', [$microsite, $link]), [
            'type' => 'menu', 'label' => 'Menú nuevo', 'url' => 'https://example.com/menu',
            'sort_order' => '2', 'is_active' => '1',
        ])->assertRedirect();
        $this->assertDatabaseHas('microsite_links', ['id' => $link->id, 'label' => 'Menú nuevo', 'sort_order' => 2]);

        $this->post(route('admin.microsites.links.toggle', [$microsite, $link]))->assertRedirect();
        $this->assertFalse($link->fresh()->is_active);
        $this->get(route('admin.microsites.show', $microsite))->assertOk()->assertSee('Menú nuevo');
    }
}
