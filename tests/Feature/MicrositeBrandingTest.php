<?php

namespace Tests\Feature;

use App\Models\Microsite;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MicrositeBrandingTest extends TestCase
{
    use RefreshDatabase;

    private function microsite(): Microsite
    {
        $organization = Organization::create(['name' => 'Café Acerca', 'slug' => 'cafe-acerca']);

        return Microsite::create([
            'organization_id' => $organization->id,
            'slug' => 'cafe-acerca',
            'title' => 'Café Acerca',
        ]);
    }

    private function fields(Microsite $microsite): array
    {
        return [
            'organization_id' => $microsite->organization_id,
            'slug' => $microsite->slug,
            'title' => $microsite->title,
            'is_active' => '1',
        ];
    }

    public function test_editor_has_color_upload_and_automatic_icon_controls(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $microsite = $this->microsite();
        $microsite->update(['logo_path' => 'microsites/demo/logo.png', 'cover_path' => 'microsites/demo/cover.png']);
        $link = $microsite->links()->create(['type' => 'whatsapp', 'label' => 'Contacto', 'url' => 'https://example.test', 'icon' => 'legacy-icon', 'is_active' => true]);
        $this->get(route('admin.microsites.edit', $microsite))->assertOk()
            ->assertSee('data-color-picker', false)->assertSee('data-color-hex', false)
            ->assertSee('data-dropzone', false)->assertSee('data-clear-file', false)
            ->assertSee('Logo actual')->assertSee('Portada actual')->assertSee('10 MB')->assertSee('Las imágenes se optimizan automáticamente al guardarlas.');
        $response = $this->get(route('admin.microsites.show', $microsite))->assertOk()
            ->assertSee('Icono automático')->assertSee('data-link-type', false)
            ->assertDontSee('name="icon"', false)->assertDontSee(route('admin.microsites.links.toggle', [$microsite, $link]))
            ->assertDontSee('Eliminar link');
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(2, $xpath->query('//input[@type="checkbox"][@name="is_active"]')->length);
        $this->put(route('admin.microsites.links.update', [$microsite, $link]), ['type' => 'instagram', 'label' => 'Fotos', 'url' => 'https://example.test/photos', 'sort_order' => 2, 'is_active' => 0])->assertRedirect();
        $this->assertSame('legacy-icon', $link->fresh()->icon);
        $this->assertFalse($link->fresh()->is_active);
        $this->get(route('microsites.public', $microsite->slug))->assertDontSee('https://example.test/photos');
    }

    public function test_valid_logo_can_be_uploaded_on_create(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->superAdmin()->create());
        $organization = Organization::create(['name' => 'Café Acerca', 'slug' => 'cafe-acerca']);

        $this->post(route('admin.microsites.store'), [
            'organization_id' => $organization->id,
            'slug' => 'cafe-acerca', 'title' => 'Café Acerca', 'is_active' => '1',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertRedirect();

        $microsite = Microsite::firstOrFail();
        $this->assertStringStartsWith("microsites/{$microsite->id}/logo/", $microsite->logo_path);
        Storage::disk('public')->assertExists($microsite->logo_path);
        $this->assertSame('image/webp', getimagesize(Storage::disk('public')->path($microsite->logo_path))['mime']);
        $this->get(route('admin.microsites.edit', $microsite))->assertOk()->assertSee('Logo actual');
    }

    public function test_valid_cover_can_be_uploaded_and_shown_publicly(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->superAdmin()->create());
        $microsite = $this->microsite();

        $this->put(route('admin.microsites.update', $microsite), array_merge($this->fields($microsite), [
            'cover' => UploadedFile::fake()->image('portada.jpg'),
        ]))->assertRedirect();

        $path = $microsite->fresh()->cover_path;
        Storage::disk('public')->assertExists($path);
        $this->assertStringEndsWith('.webp', $path);
        $this->get(route('microsites.public', $microsite->slug))->assertOk()
            ->assertSee('Portada de Café Acerca')->assertSee('storage/'.$path);
        $this->get(route('admin.microsites.show', $microsite))->assertOk()->assertSee('Portada actual');
    }

    public function test_invalid_and_oversized_files_are_rejected(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->superAdmin()->create());
        $microsite = $this->microsite();

        $this->put(route('admin.microsites.update', $microsite), array_merge($this->fields($microsite), [
            'logo' => UploadedFile::fake()->create('archivo.pdf', 100, 'application/pdf'),
        ]))->assertSessionHasErrors('logo');
        $this->put(route('admin.microsites.update', $microsite), array_merge($this->fields($microsite), [
            'cover' => UploadedFile::fake()->image('grande.jpg')->size(10241),
        ]))->assertSessionHasErrors('cover');
        $this->assertNull($microsite->fresh()->logo_path);
        $this->assertNull($microsite->fresh()->cover_path);
    }

    public function test_replacing_logo_removes_old_unshared_file(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->superAdmin()->create());
        $microsite = $this->microsite();
        $this->put(route('admin.microsites.update', $microsite), array_merge($this->fields($microsite), [
            'logo' => UploadedFile::fake()->image('old.png'),
        ]))->assertRedirect();
        $old = $microsite->fresh()->logo_path;

        $this->put(route('admin.microsites.update', $microsite), array_merge($this->fields($microsite), [
            'logo' => UploadedFile::fake()->image('new.png'),
        ]))->assertRedirect();

        $new = $microsite->fresh()->logo_path;
        $this->assertNotSame($old, $new);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($new);
    }

    public function test_removing_logo_clears_path_and_file(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->superAdmin()->create());
        $microsite = $this->microsite();
        $this->put(route('admin.microsites.update', $microsite), array_merge($this->fields($microsite), [
            'logo' => UploadedFile::fake()->image('logo.png'),
        ]))->assertRedirect();
        $old = $microsite->fresh()->logo_path;

        $this->put(route('admin.microsites.update', $microsite), array_merge($this->fields($microsite), [
            'remove_logo' => '1',
        ]))->assertRedirect();

        $this->assertNull($microsite->fresh()->logo_path);
        Storage::disk('public')->assertMissing($old);
    }

    public function test_shared_file_is_preserved_on_replacement(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->superAdmin()->create());
        $microsite = $this->microsite();
        $this->put(route('admin.microsites.update', $microsite), array_merge($this->fields($microsite), [
            'logo' => UploadedFile::fake()->image('logo.png'),
        ]))->assertRedirect();
        $shared = $microsite->fresh()->logo_path;
        Microsite::create([
            'organization_id' => $microsite->organization_id,
            'slug' => 'otro-cafe', 'title' => 'Otro Café', 'cover_path' => $shared,
        ]);

        $this->put(route('admin.microsites.update', $microsite), array_merge($this->fields($microsite), [
            'logo' => UploadedFile::fake()->image('new.png'),
        ]))->assertRedirect();

        Storage::disk('public')->assertExists($shared);
    }

    public function test_public_url_preview_and_default_icons_for_valid_types(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $microsite = $this->microsite();
        foreach (['url', 'whatsapp', 'instagram', 'facebook', 'maps', 'reviews', 'menu', 'appointment'] as $order => $type) {
            $microsite->links()->create([
                'type' => $type, 'label' => ucfirst($type),
                'url' => 'https://example.com/'.$type, 'sort_order' => $order,
            ]);
        }

        $url = route('microsites.public', $microsite->slug);
        $this->get(route('admin.microsites.show', $microsite))->assertOk()
            ->assertSee($url)->assertSee('Copiar enlace')->assertSee('Ver micrositio');
        $response = $this->get($url)->assertOk()->assertSee('Café Acerca');
        foreach (['url', 'whatsapp', 'instagram', 'facebook', 'maps', 'reviews', 'menu', 'appointment'] as $type) {
            $response->assertSee('data-link-type="'.$type.'"', false);
        }
        $response->assertSee('<svg', false);
    }

    public function test_replaced_brand_image_is_kept_when_used_as_a_product_photo(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->superAdmin()->create());
        $microsite = $this->microsite();
        $this->put(route('admin.microsites.update', $microsite), $this->fields($microsite) + [
            'cover' => UploadedFile::fake()->image('old.png'),
        ])->assertSessionHasNoErrors();
        $shared = $microsite->fresh()->cover_path;
        Microsite::create(['organization_id' => $microsite->organization_id,
            'slug' => 'obra', 'title' => 'Obra', 'kind' => 'product', 'photos' => [$shared]]);
        $this->put(route('admin.microsites.update', $microsite), $this->fields($microsite) + [
            'cover' => UploadedFile::fake()->image('new.png'),
        ])->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists($shared);
        $this->assertNotSame($shared, $microsite->fresh()->cover_path);
    }
}
