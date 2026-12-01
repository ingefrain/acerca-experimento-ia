<?php

namespace Tests\Feature;

use App\Models\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class MenuExperienceTest extends TestCase
{
    use CreatesSaas { setUp as private setUpSaas; }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpSaas();
        $this->contractSolutions(['menu']);
        $this->actingAs($this->client);
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_initial_creation_and_twenty_individual_uploads_are_idempotent(): void
    {
        $this->ra['menus']->delete();
        $this->get(route('admin.menus.index'))->assertOk()->assertSee('data-initial-menu-form', false)
            ->assertSee('data-initial-images', false)->assertDontSee('name="initial_images[]"', false)
            ->assertDontSee('multipart/form-data', false);
        $fields = ['name' => 'Café Acerca'];
        $created = $this->postJson(route('admin.menus.store'), $fields)->assertOk();
        $this->postJson(route('admin.menus.store'), $fields)->assertOk()->assertJsonPath('menu_id', $created->json('menu_id'));
        $menu = $this->a->menus()->sole();
        $draft = $menu->mediaVersions()->sole();
        $this->assertNull($menu->published_media_version_id);
        $this->assertSame(0, $draft->pages()->count());
        for ($i = 0; $i < 20; $i++) {
            $data = ['image' => UploadedFile::fake()->image('page-'.$i.'.jpg', 42, 90), 'upload_token' => (string) Str::uuid(), 'policy' => 'immediate'];
            $response = $this->post(route('admin.menus.media.pages.store', [$menu, $draft]), $data)->assertCreated()->assertJsonPath('published', true);
            if ($i === 0) {
                $this->post(route('admin.menus.media.pages.store', [$menu, $draft]), $data)->assertOk()->assertJsonPath('id', $response->json('id'));
            }
        }
        $this->assertSame(1, $this->a->menus()->count());
        $this->assertSame(20, $menu->fresh()->publishedMediaVersion->pages()->count());
        $this->get(route('menus.public', $menu->slug))->assertOk();
    }

    public function test_initial_multipart_is_rejected_and_failed_page_keeps_created_menu(): void
    {
        $this->ra['menus']->delete();
        $images = [];
        for ($i = 0; $i < 20; $i++) {
            $images[] = UploadedFile::fake()->image('page-'.$i.'.jpg', 42, 90);
        }
        $this->postJson(route('admin.menus.store'), ['name' => 'Carta', 'initial_images' => $images])
            ->assertUnprocessable()->assertJsonValidationErrors('initial_images');
        $this->assertSame(0, $this->a->menus()->count());
        $this->postJson(route('admin.menus.store'), ['name' => 'Carta'])->assertOk();
        $menu = $this->a->menus()->sole();
        $draft = $menu->mediaVersions()->sole();
        $token = (string) Str::uuid();
        $route = route('admin.menus.media.pages.store', [$menu, $draft]);
        $this->postJson($route, ['image' => UploadedFile::fake()->create('bad.txt', 1, 'text/plain'), 'upload_token' => $token, 'policy' => 'immediate'])->assertUnprocessable();
        $this->assertNotNull($menu->fresh());
        $this->assertSame(0, $draft->pages()->count());
        $this->post($route, ['image' => UploadedFile::fake()->image('retry.jpg', 42, 90), 'upload_token' => $token, 'policy' => 'immediate'])->assertCreated()->assertJsonPath('published', true);
        $this->assertSame(1, $menu->fresh()->publishedMediaVersion->pages()->count());
    }

    public function test_first_menu_can_be_created_without_images_and_opens_its_image_manager(): void
    {
        $this->ra['menus']->delete();

        $this->post(route('admin.menus.store'), ['name' => 'Carta inicial'])->assertRedirect();
        $menu = $this->a->menus()->firstOrFail();
        $this->assertSame('images', $menu->display_mode);
        $this->assertTrue($menu->is_active);
        $draft = $menu->mediaVersions()->where('status', 'draft')->firstOrFail();
        $this->assertCount(0, $draft->pages);

        $this->get(route('admin.menus.show', $menu))->assertOk()
            ->assertSee('data-menu-media-editor', false)
            ->assertSee('data-image-dropzone', false)
            ->assertSee('Aún no hay páginas de imagen.')
            ->assertDontSee('data-products-workspace', false);
    }

    public function test_single_inactive_menu_is_not_mistaken_for_an_empty_organization(): void
    {
        $menu = $this->ra['menus'];
        $menu->update(['is_active' => false]);

        $this->get(route('admin.menus.index'))->assertRedirect(route('admin.menus.show', $menu));
        $this->get(route('admin.menus.show', $menu))->assertOk()->assertSee('Inactivo')->assertDontSee('No hay menús');
    }

    public function test_multiple_menus_render_visual_mode_covers_and_legacy_pdf_placeholder(): void
    {
        $imageMenu = $this->a->menus()->create([
            'slug' => 'carta-fotografica', 'name' => 'Carta fotográfica', 'display_mode' => 'images', 'is_active' => false,
        ]);
        $imageVersion = $imageMenu->mediaVersions()->create([
            'mode' => 'images', 'status' => 'published', 'created_by' => $this->client->id, 'published_at' => now(),
        ]);
        $imagePath = "menu-pages/{$imageMenu->id}/{$imageVersion->id}/cover.webp";
        Storage::disk('local')->put($imagePath, 'private image bytes');
        $page = $imageVersion->pages()->create([
            'upload_token' => (string) Str::uuid(), 'image_path' => $imagePath,
            'width' => 420, 'height' => 900, 'file_size' => 19, 'sort_order' => 1,
        ]);
        $imageMenu->update(['published_media_version_id' => $imageVersion->id]);

        $pdfMenu = $this->a->menus()->create([
            'slug' => 'carta-pdf', 'name' => 'Carta PDF', 'display_mode' => 'pdf',
        ]);
        $pdfVersion = $pdfMenu->mediaVersions()->create([
            'mode' => 'pdf', 'status' => 'published', 'created_by' => $this->client->id,
            'pdf_path' => "menu-pdfs/{$pdfMenu->id}/1/carta.pdf", 'pdf_size' => 42, 'pdf_sha256' => str_repeat('a', 64),
            'pdf_pages' => 2, 'published_at' => now(),
        ]);
        Storage::disk('local')->put($pdfVersion->pdf_path, '%PDF fake bytes');
        $pdfMenu->update(['published_media_version_id' => $pdfVersion->id]);

        $productMenu = $this->a->menus()->create([
            'slug' => 'carta-productos', 'name' => 'Carta de productos', 'display_mode' => 'products',
        ]);
        $category = $productMenu->categories()->create(['name' => 'Desayunos', 'is_active' => true]);
        Storage::disk('public')->put('menu-covers/desayuno.webp', 'public cover bytes');
        $category->items()->create(['name' => 'Chilaquiles', 'image_path' => 'menu-covers/desayuno.webp', 'is_active' => true]);

        $response = $this->get(route('admin.menus.index'))->assertOk()->assertViewHas('menus');
        $response->assertSee('menu-list-cards', false)->assertDontSee('<table', false)
            ->assertSee('Carta fotográfica')->assertSee('Carta PDF')->assertSee('Carta de productos')
            ->assertSee('Menú visual')->assertSee('Productos y categorías')
            ->assertSee('Inactivo')->assertSee('Sin páginas visuales')
            ->assertSee(route('admin.menus.media.preview-image', [$imageMenu, $imageVersion, $page]), false)
            ->assertSee(asset('storage/menu-covers/desayuno.webp'), false)
            ->assertDontSee($imagePath)->assertDontSee($pdfVersion->pdf_path);
    }

    public function test_detail_has_three_ordered_quick_actions_and_respects_public_menu_state(): void
    {
        $menu = $this->ra['menus'];
        $response = $this->get(route('admin.menus.show', $menu))->assertOk()
            ->assertSee('Configuración')->assertSee('Ver menú')->assertSee('Ver QR')
            ->assertDontSee('>Editar<', false)->assertDontSee('Compartir enlace');
        $response->assertSee('data-public-qr-open', false)
            ->assertSee('data-public-url', false)->assertSee('data-public-copy', false)
            ->assertSee('data-public-share', false)->assertSee('data-public-download', false)
            ->assertSee('QR simple')->assertSee('QR con logo')
            ->assertSee(route('admin.menus.edit', $menu), false)
            ->assertSee('target="_blank" rel="noopener noreferrer"', false)
            ->assertSee('href="'.route('menus.public', $menu->slug).'" target="_blank"', false);

        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $containers = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " menu-quick-actions ")]');
        $this->assertSame(1, $containers->length);
        $actions = $xpath->query('./a[contains(concat(" ", normalize-space(@class), " "), " menu-quick-action ")] | ./button[contains(concat(" ", normalize-space(@class), " "), " menu-quick-action ")]', $containers->item(0));
        $this->assertSame(3, $actions->length);
        $this->assertSame(['Configuración', 'Ver menú', 'Ver QR'], array_map(
            fn ($node) => trim($node->textContent), iterator_to_array($actions)
        ));
        $this->assertSame('button', strtolower($actions->item(2)->tagName));
        $this->assertSame(route('menus.public', $menu->slug), $actions->item(1)->getAttribute('href'));
        $this->assertSame('_blank', $actions->item(1)->getAttribute('target'));
        $this->assertSame('noopener noreferrer', $actions->item(1)->getAttribute('rel'));

        $this->get(route('menus.public', $menu->slug))->assertOk();
        $menu->update(['is_active' => false]);
        $this->get(route('menus.public', $menu->slug))->assertOk()
            ->assertSee('<h1>Menú inactivo</h1>', false)
            ->assertDontSee('Café americano');
        $this->get(route('admin.menus.show', $menu))->assertOk()
            ->assertSee('Inactivo')->assertSee('Ver menú')
            ->assertSee('href="'.route('menus.public', $menu->slug).'" target="_blank"', false);

        $this->get(route('admin.menus.edit', $menu))->assertOk()
            ->assertSee('Configuración del menú')
            ->assertSee('name="display_mode"', false)
            ->assertSee('name="publication_policy"', false)
            ->assertSee('Crear otro menú')
            ->assertDontSee('data-menu-media-editor', false)
            ->assertDontSee('data-page-grid', false)
            ->assertDontSee('data-products-workspace', false)
            ->assertDontSee('Arrastra imágenes aquí');
    }

    public function test_visual_draft_labels_the_products_mode_as_the_published_mode(): void
    {
        $menu = $this->ra['menus'];
        $menu->update(['display_mode' => 'products']);

        $this->postJson(route('admin.menus.media.drafts.store', $menu), ['mode' => 'images'])
            ->assertOk();

        $this->get(route('admin.menus.show', $menu))->assertOk()
            ->assertSee('Menú digital · Menú visual')
            ->assertSee('borrador; el público conserva Productos y categorías')
            ->assertSee('Publicado:')
            ->assertSee('Productos y categorías')
            ->assertSee('Arrastra imágenes o un PDF')
            ->assertDontSee('data-pdf-thumbnail', false)
            ->assertSee('data-pdf-waiting hidden', false)
            ->assertSee('data-pdf-processing hidden', false)
            ->assertSee('data-pdf-file-info', false)
            ->assertDontSee('Último PDF convertido:');
    }

    public function test_completed_pdf_is_reported_compactly_without_a_second_thumbnail(): void
    {
        $menu = $this->ra['menus'];
        $version = $menu->mediaVersions()->create([
            'mode' => 'pdf', 'status' => 'draft', 'created_by' => $this->client->id,
            'pdf_pages' => 2, 'pdf_name' => 'carta-noviembre.pdf',
            'pdf_thumbnail_path' => "menu-pdf-jobs/{$menu->id}/thumb.webp", 'conversion_state' => 'ready',
        ]);
        $version->pages()->create([
            'upload_token' => (string) Str::uuid(), 'image_path' => "menu-pdf-jobs/{$menu->id}/page-1.webp",
            'width' => 420, 'height' => 900, 'file_size' => 1200, 'sort_order' => 1,
        ]);

        $html = $this->get(route('admin.menus.show', $menu))->assertOk()->getContent();
        $this->assertStringContainsString('data-pdf-file-info', $html);
        $this->assertDoesNotMatchRegularExpression('/<div class="menu-pdf-file-info"[^>]*\shidden(?:\s|>)/', $html);
        $this->assertStringContainsString('Último PDF convertido: carta-noviembre.pdf · 2 páginas incorporadas', $html);
        $this->assertStringNotContainsString('data-pdf-thumbnail', $html);
        $this->assertStringContainsString('data-pdf-file-info role="status" aria-live="polite"', $html);
    }

    public function test_configuration_switch_starts_a_draft_and_pending_changes_cannot_be_switched_away(): void
    {
        $menu = $this->ra['menus'];
        $this->put(route('admin.menus.update', $menu), $this->settings($menu, ['display_mode' => 'images', 'publication_policy' => 'draft']))
            ->assertRedirect(route('admin.menus.show', $menu));
        $draft = $menu->fresh()->mediaVersions()->where('status', 'draft')->firstOrFail();
        $this->assertSame('images', $draft->mode);
        $this->assertSame('products', $menu->fresh()->display_mode);
        $this->get(route('admin.menus.show', $menu))->assertOk()
            ->assertSee('data-policy="draft"', false)
            ->assertSee('data-menu-media-editor', false)
            ->assertDontSee('data-products-workspace', false);

        $this->post(route('admin.menus.media.pages.store', [$menu, $draft]), [
            'image' => UploadedFile::fake()->image('draft.jpg', 420, 900),
            'upload_token' => (string) Str::uuid(), 'policy' => 'draft',
        ])->assertCreated()->assertJsonPath('pending_changes', true);

        $this->put(route('admin.menus.update', $menu), $this->settings($menu, ['display_mode' => 'products', 'publication_policy' => 'immediate']))
            ->assertSessionHasErrors('display_mode');
        $this->put(route('admin.menus.update', $menu), $this->settings($menu, ['display_mode' => 'images', 'publication_policy' => 'immediate']))
            ->assertSessionHasErrors('publication_policy');
        $this->assertSame('products', $menu->fresh()->display_mode);
        $this->assertSame('draft', $draft->fresh()->status);

        $this->patchJson(route('admin.menus.status', $menu), ['is_active' => false])
            ->assertOk()->assertJsonPath('is_active', false);
        $this->assertFalse($menu->fresh()->is_active);
        $this->assertSame('products', $menu->fresh()->display_mode);
        $this->assertSame('draft', $draft->fresh()->status);

        $this->patchJson(route('admin.menus.status', $menu), ['is_active' => true])
            ->assertOk()->assertJsonPath('is_active', true);
        $this->assertTrue($menu->fresh()->is_active);
        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_menu_status_endpoint_saves_only_state_and_later_settings_do_not_overwrite_it(): void
    {
        $menu = $this->ra['menus'];
        $form = $this->get(route('admin.menus.edit', $menu))->assertOk()->getContent();
        $dom = new \DOMDocument();
        @$dom->loadHTML($form);
        $xpath = new \DOMXPath($dom);
        $settingsForm = $xpath->query('//form[contains(concat(" ", normalize-space(@class), " "), " menu-settings-form ")]')->item(0);
        $this->assertNotNull($settingsForm);
        $this->assertSame(2, $xpath->query('.//*[@name="is_active" and @form="menu-status-form"]', $settingsForm)->length);
        $this->assertSame(2, $xpath->query('//*[@form="menu-status-form" and @name="is_active"]')->length);
        $this->assertStringContainsString('Guardado automático', $form);

        $this->patchJson(route('admin.menus.status', $menu), ['is_active' => false])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('is_active', false);
        $this->assertFalse($menu->fresh()->is_active);

        $settings = $this->settings($menu->fresh());
        unset($settings['is_active']);
        $settings['name'] = 'Carta con cambios generales';
        $this->put(route('admin.menus.update', $menu), $settings)->assertRedirect(route('admin.menus.show', $menu));
        $this->assertSame('Carta con cambios generales', $menu->fresh()->name);
        $this->assertFalse($menu->fresh()->is_active);

        $settings['is_active'] = true;
        $this->put(route('admin.menus.update', $menu), $settings)->assertSessionHasErrors('is_active');
        $this->assertFalse($menu->fresh()->is_active);

        $this->patchJson(route('admin.menus.status', $menu), ['is_active' => true])
            ->assertOk()->assertJsonPath('is_active', true);
        $this->assertTrue($menu->fresh()->is_active);
    }

    public function test_status_endpoint_preserves_pending_draft_and_respects_tenant_authorization(): void
    {
        $menu = $this->ra['menus'];
        $draft = $menu->mediaVersions()->create(['mode' => 'images', 'status' => 'draft']);
        $draft->pages()->create([
            'upload_token' => (string) Str::uuid(), 'image_path' => 'draft/private.webp',
            'width' => 420, 'height' => 900, 'file_size' => 100,
        ]);

        $this->patchJson(route('admin.menus.status', $menu), ['is_active' => false])
            ->assertOk()->assertJsonPath('is_active', false);
        $this->assertSame('draft', $draft->fresh()->status);
        $this->assertSame(1, $draft->pages()->count());
        $this->assertNull($menu->fresh()->published_media_version_id);
        $this->assertSame('products', $menu->fresh()->display_mode);

        $this->patchJson(route('admin.menus.status', $this->rb['menus']), ['is_active' => false])
            ->assertNotFound();
        $this->assertTrue($this->rb['menus']->fresh()->is_active);
    }

    public function test_status_endpoint_is_patch_only_and_uses_web_csrf_middleware(): void
    {
        $route = app('router')->getRoutes()->getByName('admin.menus.status');
        $this->assertSame(['PATCH'], $route->methods());
        $this->assertContains('web', $route->gatherMiddleware());
        $this->patchJson(route('admin.menus.status', $this->ra['menus']), ['is_active' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('is_active');
    }

    public function test_direct_urls_cannot_bypass_tenant_isolation_or_menu_coverage(): void
    {
        $this->get(route('admin.menus.show', $this->rb['menus']))->assertNotFound();

        $this->contractSolutions([]);
        $this->get(route('menus.public', $this->ra['menus']->slug))->assertStatus(503);
        $this->get(route('admin.menus.create'))->assertForbidden();
        $this->post(route('admin.menus.store'), ['name' => 'Fuera de cobertura'])->assertForbidden();
    }

    private function settings(Menu $menu, array $overrides = []): array
    {
        return array_merge([
            'organization_id' => $this->a->id,
            'branch_id' => '',
            'slug' => $menu->slug,
            'name' => $menu->name,
            'description' => $menu->description,
            'currency' => 'MXN',
            'display_mode' => $menu->display_mode,
            'publication_policy' => 'immediate',
        ], $overrides);
    }
}
