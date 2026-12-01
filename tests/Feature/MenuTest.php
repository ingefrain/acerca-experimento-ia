<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Microsite;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MenuTest extends TestCase
{
    use RefreshDatabase;

    private function organization(): Organization
    {
        return Organization::create(['name' => 'Café Acerca', 'slug' => 'cafe-acerca']);
    }

    private function menu(array $attributes = []): Menu
    {
        return Menu::create(array_merge([
            'organization_id' => $this->organization()->id,
            'slug' => 'cafe-acerca-menu', 'name' => 'Café Acerca', 'currency' => 'MXN',
        ], $attributes));
    }

    private function category(Menu $menu, array $attributes = []): MenuCategory
    {
        return $menu->categories()->create(array_merge(['name' => 'Cafés', 'sort_order' => 0], $attributes));
    }

    private function menuFields(Menu $menu): array
    {
        return [
            'organization_id' => $menu->organization_id, 'slug' => $menu->slug,
            'name' => $menu->name, 'currency' => 'MXN', 'is_active' => '1',
        ];
    }

    public function test_admin_requires_authentication(): void
    {
        $this->get('/admin/menus')->assertRedirect('/login');
        $this->get('/admin/menus/create')->assertRedirect('/login');
        $this->post('/admin/menus', [])->assertRedirect('/login');
    }

    public function test_menu_can_be_created_and_edited(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $organization = $this->organization();
        $this->get('/admin/menus/create')->assertOk();

        $this->post('/admin/menus', [
            'organization_id' => $organization->id, 'slug' => 'cafe-menu',
            'name' => 'Café', 'currency' => 'MXN', 'is_active' => '1',
        ])->assertRedirect();
        $menu = Menu::where('slug', 'cafe-menu')->firstOrFail();
        $this->assertSame($organization->id, $menu->organization_id);
        $this->get(route('admin.menus.edit', $menu))->assertOk();

        $this->put(route('admin.menus.update', $menu), [
            'organization_id' => $organization->id, 'slug' => 'cafe-menu',
            'name' => 'Café nuevo', 'currency' => 'MXN',
        ])->assertRedirect();
        $this->patchJson(route('admin.menus.status', $menu), ['is_active' => false])->assertOk();
        $this->assertDatabaseHas('menus', ['id' => $menu->id, 'name' => 'Café nuevo', 'is_active' => false]);
    }

    public function test_retried_creation_is_idempotent_and_slug_collisions_still_fail(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $menu = $this->menu();
        $this->post('/admin/menus', $this->menuFields($menu))->assertRedirect(route('admin.menus.show', $menu));
        $this->assertDatabaseCount('menus', 1);
        $this->post('/admin/menus', array_merge($this->menuFields($menu), ['name' => 'Otro menú']))->assertSessionHasErrors('slug');
        $this->assertDatabaseCount('menus', 1);
    }

    public function test_category_and_product_can_be_created_and_edited(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $menu = $this->menu();
        $this->post(route('admin.menus.categories.store', $menu), [
            'name' => 'Cafés', 'sort_order' => '2', 'is_active' => '1',
        ])->assertRedirect();
        $category = $menu->categories()->firstOrFail();
        $this->put(route('admin.menus.categories.update', [$menu, $category]), [
            'name' => 'Café caliente', 'sort_order' => '1', 'is_active' => '1',
        ])->assertRedirect();
        $this->assertDatabaseHas('menu_categories', ['id' => $category->id, 'name' => 'Café caliente', 'sort_order' => 1]);

        $this->post(route('admin.menus.items.store', [$menu, $category]), [
            'name' => 'Latte', 'description' => 'Con leche', 'price' => '120.00',
            'sort_order' => '3', 'is_active' => '1',
        ])->assertRedirect();
        $item = $category->items()->firstOrFail();
        $this->assertSame('120.00', $item->price);
        $this->put(route('admin.menus.items.update', [$menu, $category, $item]), [
            'name' => 'Latte grande', 'price' => '125.50', 'sort_order' => '1', 'is_active' => '1',
        ])->assertRedirect();
        $this->assertDatabaseHas('menu_items', ['id' => $item->id, 'name' => 'Latte grande', 'sort_order' => 1]);
        $this->get(route('admin.menus.show', $menu))->assertOk()
            ->assertViewHas('categoryCount', 1)->assertViewHas('itemCount', 1)
            ->assertSee(route('menus.public', $menu->slug))->assertSee('data-public-copy', false)->assertSee('Copiar enlace');
    }

    public function test_public_menu_filters_inactive_records_and_orders_items(): void
    {
        $menu = $this->menu(['description' => 'Precios de ejemplo']);
        $late = $this->category($menu, ['name' => 'Alimentos', 'sort_order' => 20]);
        $early = $this->category($menu, ['name' => 'Cafés', 'sort_order' => 10]);
        $hidden = $this->category($menu, ['name' => 'Oculta', 'sort_order' => 0, 'is_active' => false]);
        $late->items()->create(['name' => 'Croissant', 'price' => '55.00']);
        $early->items()->create(['name' => 'Latte', 'price' => '120.00', 'sort_order' => 20]);
        $early->items()->create(['name' => 'Espresso', 'price' => '45.00', 'sort_order' => 10]);
        $early->items()->create(['name' => 'No visible', 'sort_order' => 0, 'is_active' => false]);
        $hidden->items()->create(['name' => 'Secreto']);

        $this->get('/m/cafe-acerca-menu')->assertOk()
            ->assertSee('Precios de ejemplo')
            ->assertSeeInOrder(['Cafés', 'Espresso', 'Latte', 'Alimentos', 'Croissant'])
            ->assertSee('$120.00')->assertDontSee('Oculta')->assertDontSee('Secreto')->assertDontSee('No visible');
    }

    public function test_missing_menu_is_not_public_and_inactive_menu_has_a_private_status_page(): void
    {
        $this->get('/m/no-existe')->assertNotFound();
        $menu = $this->menu(['is_active' => false]);
        $category = $this->category($menu, ['name' => 'Categoría privada']);
        $category->items()->create(['name' => 'Producto privado', 'price' => '999.00']);

        $url = route('menus.public', $menu->slug);
        $this->get($url)->assertOk()
            ->assertSee('<h1>Menú inactivo</h1>', false)
            ->assertSee('Este menú no está disponible por el momento')
            ->assertDontSee('Categoría privada')->assertDontSee('Producto privado')->assertDontSee('$999.00')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $menu->update(['is_active' => true]);
        $this->get($url)->assertOk()->assertSee('Categoría privada')->assertSee('Producto privado');
    }

    public function test_active_products_menu_without_public_products_shows_empty_state(): void
    {
        $menu = $this->menu();
        $empty = $this->category($menu, ['name' => 'Categoría sin productos']);
        $empty->items()->create(['name' => 'Producto apagado', 'is_active' => false]);
        $hidden = $this->category($menu, ['name' => 'Categoría apagada', 'is_active' => false]);
        $hidden->items()->create(['name' => 'Producto oculto']);

        $this->get(route('menus.public', $menu->slug))->assertOk()
            ->assertSee('<h1>Menú sin contenido</h1>', false)
            ->assertSee('Este menú aún no tiene contenido disponible')
            ->assertDontSee('Categoría sin productos')->assertDontSee('Categoría apagada')
            ->assertDontSee('Producto apagado')->assertDontSee('Producto oculto')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_inactive_visual_menu_hides_published_page_and_its_direct_media_route(): void
    {
        $menu = $this->menu(['display_mode' => 'images', 'is_active' => false]);
        $version = $menu->mediaVersions()->create(['mode' => 'images', 'status' => 'published']);
        $page = $version->pages()->create([
            'upload_token' => (string) \Illuminate\Support\Str::uuid(), 'image_path' => 'published/private-menu.webp',
            'width' => 400, 'height' => 600, 'file_size' => 100,
        ]);
        $menu->update(['published_media_version_id' => $version->id]);

        $this->get(route('menus.public', $menu->slug))->assertOk()
            ->assertSee('<h1>Menú inactivo</h1>', false)
            ->assertDontSee('private-menu.webp')->assertDontSee('<img', false);
        $this->get(route('menus.media.image', [$menu->slug, $page->id]))->assertNotFound();
    }

    public function test_visual_publication_ignores_drafts_and_empty_publication_recovers_when_published(): void
    {
        $menu = $this->menu(['display_mode' => 'images']);
        $published = $menu->mediaVersions()->create(['mode' => 'images', 'status' => 'published']);
        $draft = $menu->mediaVersions()->create(['mode' => 'images', 'status' => 'draft']);
        $menu->update(['published_media_version_id' => $published->id]);
        $draft->pages()->create([
            'upload_token' => (string) \Illuminate\Support\Str::uuid(), 'image_path' => 'private/draft-only.webp',
            'width' => 400, 'height' => 600, 'file_size' => 100,
        ]);

        $url = route('menus.public', $menu->slug);
        $this->get($url)->assertOk()->assertSee('<h1>Menú sin contenido</h1>', false)
            ->assertDontSee('draft-only.webp')->assertDontSee('Página 1');

        $page = $published->pages()->create([
            'upload_token' => (string) \Illuminate\Support\Str::uuid(), 'image_path' => 'published/page.webp',
            'width' => 400, 'height' => 600, 'file_size' => 100,
        ]);
        $draft->pages()->delete();
        $this->get($url)->assertOk()->assertSee(route('menus.media.image', [$menu->slug, $page->id]))
            ->assertDontSee('Menú sin contenido')->assertDontSee('draft-only.webp');
    }

    public function test_pdf_publication_without_published_pages_does_not_expose_a_draft(): void
    {
        $menu = $this->menu(['display_mode' => 'pdf']);
        $published = $menu->mediaVersions()->create([
            'mode' => 'pdf', 'status' => 'published', 'pdf_path' => 'menus/published.pdf',
            'pdf_pages' => 2, 'conversion_state' => 'ready',
        ]);
        $draft = $menu->mediaVersions()->create(['mode' => 'pdf', 'status' => 'draft']);
        $menu->update(['published_media_version_id' => $published->id]);
        $draft->pages()->create([
            'upload_token' => (string) \Illuminate\Support\Str::uuid(), 'image_path' => 'private/draft-page.webp',
            'width' => 400, 'height' => 600, 'file_size' => 100,
        ]);

        $this->get(route('menus.public', $menu->slug))->assertOk()
            ->assertSee('<h1>Menú sin contenido</h1>', false)
            ->assertDontSee('draft-page.webp')->assertDontSee('data-menu-pdf');
    }

    public function test_category_and_product_can_be_toggled(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $menu = $this->menu();
        $category = $this->category($menu);
        $item = $category->items()->create(['name' => 'Espresso']);
        $this->post(route('admin.menus.categories.toggle', [$menu, $category]))->assertRedirect();
        $this->assertFalse($category->fresh()->is_active);
        $this->post(route('admin.menus.items.toggle', [$menu, $category, $item]))->assertRedirect();
        $this->assertFalse($item->fresh()->is_active);
    }

    public function test_valid_image_is_stored_and_invalid_image_rejected(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->superAdmin()->create());
        $menu = $this->menu();
        $category = $this->category($menu);

        $this->post(route('admin.menus.items.store', [$menu, $category]), [
            'name' => 'Espresso', 'sort_order' => '0', 'is_active' => '1',
            'image' => UploadedFile::fake()->image('espresso.png'),
        ])->assertRedirect();
        $item = $category->items()->firstOrFail();
        Storage::disk('public')->assertExists($item->image_path);
        $this->assertStringStartsWith("menu-items/{$item->id}/", $item->image_path);
        $this->assertSame('image/webp', getimagesize(Storage::disk('public')->path($item->image_path))['mime']);
        $this->get(route('menus.public', $menu->slug))->assertOk()->assertSee('storage/'.$item->image_path);

        $this->post(route('admin.menus.items.store', [$menu, $category]), [
            'name' => 'Archivo malo', 'sort_order' => '1', 'is_active' => '1',
            'image' => UploadedFile::fake()->create('malo.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('image');
        $this->post(route('admin.menus.items.store', [$menu, $category]), [
            'name' => 'Muy grande', 'sort_order' => '2', 'is_active' => '1',
            'image' => UploadedFile::fake()->image('grande.jpg')->size(10241),
        ])->assertSessionHasErrors('image');
        $this->assertDatabaseCount('menu_items', 1);
    }

    public function test_image_replacement_and_removal_do_not_delete_shared_file(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->superAdmin()->create());
        $menu = $this->menu();
        $category = $this->category($menu);
        $item = $category->items()->create(['name' => 'Espresso']);
        $fields = ['name' => 'Espresso', 'sort_order' => '0', 'is_active' => '1'];
        $this->put(route('admin.menus.items.update', [$menu, $category, $item]), array_merge($fields, [
            'image' => UploadedFile::fake()->image('old.png'),
        ]))->assertRedirect();
        $old = $item->fresh()->image_path;
        $other = $category->items()->create(['name' => 'Doble', 'image_path' => $old]);

        $this->put(route('admin.menus.items.update', [$menu, $category, $item]), array_merge($fields, [
            'image' => UploadedFile::fake()->image('new.png'),
        ]))->assertRedirect();
        $new = $item->fresh()->image_path;
        Storage::disk('public')->assertExists($old);
        Storage::disk('public')->assertExists($new);

        $this->put(route('admin.menus.items.update', [$menu, $category, $other]), [
            'name' => 'Doble', 'sort_order' => '0', 'is_active' => '1', 'remove_image' => '1',
        ])->assertRedirect();
        Storage::disk('public')->assertExists($old); // A different product cannot delete the original owner's asset.
        $this->put(route('admin.menus.items.update', [$menu, $category, $item]), array_merge($fields, ['remove_image' => '1']))->assertRedirect();
        Storage::disk('public')->assertMissing($new);
    }

    public function test_microsite_can_link_to_public_menu(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $menu = $this->menu();
        $microsite = Microsite::create([
            'organization_id' => $menu->organization_id,
            'slug' => 'cafe-acerca', 'title' => 'Café Acerca',
        ]);
        $url = route('menus.public', $menu->slug);

        $this->post(route('admin.microsites.links.store', $microsite), [
            'type' => 'menu', 'label' => 'Ver menú', 'url' => $url,
            'sort_order' => '0', 'is_active' => '1',
        ])->assertRedirect();

        $this->get(route('microsites.public', $microsite->slug))->assertOk()->assertSee($url);
        $this->get($url)->assertOk();
    }
}
