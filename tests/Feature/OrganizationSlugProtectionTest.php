<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class OrganizationSlugProtectionTest extends TestCase
{
    use CreatesSaas, RefreshDatabase { CreatesSaas::setUp as private setUpSaas; }

    protected function setUp(): void
    {
        $this->setUpSaas();
        $this->contractSolutions(['appointments', 'menu', 'microsite', 'smart-links']);
    }

    public function test_organization_admin_sees_public_url_without_an_editable_slug(): void
    {
        $this->actingAs($this->client);

        foreach ([route('admin.my-business.show'), route('admin.organizations.edit', $this->a)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee(route('booking.show', $this->a->slug), false)
                ->assertSee('puede estar vinculada')
                ->assertDontSee('name="slug"', false)
                ->assertDontSee('Cambiar dirección pública');
        }
    }

    public function test_client_requests_cannot_change_slug_but_name_updates_keep_it_stable(): void
    {
        $this->actingAs($this->client);

        $this->put(route('admin.my-business.update'), ['name' => 'Café Emiliano Guadalajara'])
            ->assertSessionHasNoErrors();
        $this->assertSame('negocio-a', $this->a->fresh()->slug);
        $this->get(route('booking.show', 'negocio-a'))->assertOk();

        $this->put(route('admin.my-business.update'), ['name' => 'Manipulado', 'slug' => 'slug-manipulado'])
            ->assertSessionHasErrors('slug');
        $this->put(route('admin.organizations.update', $this->a), [
            'intent' => 'details', 'name' => 'Manipulado', 'slug' => 'slug-manipulado', 'is_active' => 1,
        ])->assertSessionHasErrors('slug');
        $this->put(route('admin.organizations.update', $this->a), [
            'intent' => 'slug', 'slug' => 'slug-manipulado', 'slug_change_confirmed' => 1,
        ])->assertForbidden();

        $this->assertSame('negocio-a', $this->a->fresh()->slug);
        $this->assertSame('Café Emiliano Guadalajara', $this->a->fresh()->name);
    }

    public function test_editor_and_viewer_can_only_read_the_public_slug(): void
    {
        $this->actingAs($this->client);

        foreach (['organization_editor', 'organization_viewer'] as $role) {
            $this->role($role);
            $this->get(route('admin.my-business.show'))->assertOk()
                ->assertSee(route('booking.show', 'negocio-a'), false)
                ->assertDontSee('name="slug"', false);
            $this->put(route('admin.my-business.update'), ['name' => 'Manipulado', 'slug' => 'slug-manipulado'])
                ->assertForbidden();
            $this->put(route('admin.organizations.update', $this->a), [
                'intent' => 'slug', 'slug' => 'slug-manipulado', 'slug_change_confirmed' => 1,
            ])->assertForbidden();
        }

        $this->assertSame('negocio-a', $this->a->fresh()->slug);
    }

    public function test_super_admin_changes_slug_only_through_confirmed_advanced_action(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get(route('admin.organizations.edit', $this->a))->assertOk()
            ->assertSee('Acción avanzada · Dirección pública')
            ->assertSee('Cambiar el slug puede afectar enlaces públicos')
            ->assertSee('name="slug_change_confirmed"', false);

        $this->put(route('admin.organizations.update', $this->a), [
            'intent' => 'details', 'name' => 'Manipulado', 'slug' => 'atajo-no-permitido', 'is_active' => 1,
        ])->assertSessionHasErrors('slug');

        $payload = ['intent' => 'slug', 'slug' => 'negocio-renombrado'];
        $this->put(route('admin.organizations.update', $this->a), $payload)
            ->assertSessionHasErrors('slug_change_confirmed');
        $this->assertSame('negocio-a', $this->a->fresh()->slug);

        $this->put(route('admin.organizations.update', $this->a), $payload + ['slug_change_confirmed' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('negocio-renombrado', $this->a->fresh()->slug);
        $this->get(route('booking.show', 'negocio-a'))->assertNotFound();
        $this->get(route('booking.show', 'negocio-renombrado'))->assertOk();
    }

    public function test_slug_remains_unique_and_creation_generates_a_stable_available_value(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->put(route('admin.organizations.update', $this->a), [
            'intent' => 'slug', 'slug' => $this->b->slug, 'slug_change_confirmed' => 1,
        ])->assertSessionHasErrors('slug');
        $this->assertSame('negocio-a', $this->a->fresh()->slug);

        Organization::create(['name' => 'Café Emiliano', 'slug' => 'cafe-emiliano']);
        $this->post(route('admin.organizations.store'), ['intent' => 'details', 'name' => 'Café Emiliano', 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $created = Organization::where('slug', 'cafe-emiliano-2')->firstOrFail();
        $this->put(route('admin.organizations.update', $created), ['intent' => 'details', 'name' => 'Nombre distinto', 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('cafe-emiliano-2', $created->fresh()->slug);
    }

    public function test_independent_public_identifiers_survive_organization_slug_change(): void
    {
        $category = $this->ra['menus']->categories()->create(['name' => 'Cafés', 'is_active' => true]);
        $category->items()->create(['name' => 'Café americano', 'price' => '35.00', 'is_active' => true]);

        $this->actingAs(User::factory()->superAdmin()->create());
        $this->put(route('admin.organizations.update', $this->a), [
            'intent' => 'slug', 'slug' => 'nuevo-negocio-a', 'slug_change_confirmed' => 1,
        ])->assertSessionHasNoErrors();

        $this->get('/t/AAA')->assertRedirect('https://example.com');
        $this->get('/c/aaa')->assertOk()->assertSee('AAA');
        $this->get('/m/aaa')->assertOk()->assertSee('AAA');
    }
}
