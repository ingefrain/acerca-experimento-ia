<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuDeletionAudit;
use App\Models\MenuMediaVersion;
use App\Models\MenuPdfJob;
use App\Services\MenuDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class MenuDeletionTest extends TestCase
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

    public function test_deletes_published_visual_menu_and_preserves_pdf_job_history_in_audit(): void
    {
        $menu = $this->ra['menus'];
        $version = $menu->mediaVersions()->create(['mode' => 'pdf', 'status' => 'published', 'created_by' => $this->client->id, 'published_at' => now(), 'pdf_pages' => 1, 'conversion_state' => 'ready']);
        $menu->update(['display_mode' => 'pdf', 'published_media_version_id' => $version->id]);
        $directory = 'menu-pdf-jobs/'.Str::uuid();
        $page = $directory.'/page-01.webp';
        $version->update(['pdf_thumbnail_path' => $directory.'/thumbnail.webp']);
        $version->pages()->create(['upload_token' => (string) Str::uuid(), 'image_path' => $page, 'width' => 2, 'height' => 2, 'file_size' => 4, 'sort_order' => 1]);
        $jobId = (string) Str::uuid();
        $jobDirectory = 'menu-pdf-jobs/'.$jobId;
        // The generated paths are deliberately scoped to the job UUID.
        $version->pages()->update(['image_path' => $jobDirectory.'/page-01.webp']);
        $version->update(['pdf_thumbnail_path' => $jobDirectory.'/thumbnail.webp']);
        foreach ([$jobDirectory.'/page-01.webp', $jobDirectory.'/thumbnail.webp', $jobDirectory.'/manifest.json'] as $path) Storage::disk('local')->put($path, 'x');
        $job = MenuPdfJob::create(['id' => $jobId, 'organization_id' => $menu->organization_id, 'menu_id' => $menu->id, 'version_id' => $version->id, 'source_version_id' => $version->id, 'upload_token' => (string) Str::uuid(), 'policy' => 'immediate', 'state' => 'completed', 'directory' => $jobDirectory, 'reserved_bytes' => 100, 'attempts' => 1, 'total_pages' => 1, 'completed_pages' => 1, 'available_at' => now(), 'expires_at' => now()->addDay(), 'finished_at' => now(), 'source_deleted_at' => now()]);

        $this->delete(route('admin.menus.destroy', $menu))->assertRedirect(route('admin.menus.index'));
        $this->assertDatabaseMissing('menus', ['id' => $menu->id]);
        $this->assertDatabaseMissing('menu_pdf_jobs', ['id' => $job->id]);
        $this->assertDatabaseMissing('menu_media_pages', ['image_path' => $jobDirectory.'/page-01.webp']);
        $this->assertDatabaseMissing('menu_media_versions', ['pdf_thumbnail_path' => $jobDirectory.'/thumbnail.webp']);
        $audit = MenuDeletionAudit::sole();
        $this->assertSame($menu->organization_id, $audit->organization_id);
        $this->assertSame(1, $audit->snapshot['pdf_jobs'][0]['completed_pages']);
        $this->assertSame([], $audit->cleanup_paths);
        $this->assertNotNull($audit->cleaned_at);
        Storage::disk('local')->assertMissing($jobDirectory.'/page-01.webp');
        Storage::disk('local')->assertMissing($jobDirectory);
        $this->assertDatabaseHas('organizations', ['id' => $this->a->id]);
        $this->assertDatabaseHas('menus', ['id' => $this->rb['menus']->id]);
    }

    public function test_active_pdf_job_blocks_menu_deletion_without_changes(): void
    {
        $menu = $this->ra['menus'];
        $version = $menu->mediaVersions()->create(['mode' => 'pdf', 'status' => 'draft']);
        $id = (string) Str::uuid();
        MenuPdfJob::create(['id' => $id, 'organization_id' => $menu->organization_id, 'menu_id' => $menu->id, 'version_id' => $version->id, 'source_version_id' => $version->id, 'upload_token' => (string) Str::uuid(), 'policy' => 'immediate', 'state' => 'processing', 'directory' => 'menu-pdf-jobs/'.$id, 'reserved_bytes' => 100, 'available_at' => now(), 'expires_at' => now()->addDay()]);
        $this->delete(route('admin.menus.destroy', $menu))->assertRedirect();
        $this->assertDatabaseHas('menus', ['id' => $menu->id]);
        $this->assertDatabaseHas('menu_pdf_jobs', ['id' => $id, 'state' => 'processing']);
        $this->assertDatabaseCount('menu_deletion_audits', 0);
    }

    public function test_empty_and_structured_menus_with_owned_product_images_can_be_deleted(): void
    {
        $empty = $this->a->menus()->create(['name' => 'Menú vacío', 'slug' => 'menu-vacio']);
        $this->delete(route('admin.menus.destroy', $empty))->assertRedirect(route('admin.menus.index'));
        $this->assertDatabaseMissing('menus', ['id' => $empty->id]);

        $menu = $this->a->menus()->create(['name' => 'Menú estructurado', 'slug' => 'menu-estructurado', 'display_mode' => 'products']);
        $category = $menu->categories()->create(['name' => 'Bebidas']);
        $item = $category->items()->create(['name' => 'Café', 'price' => 40]);
        $path = "menu-items/{$item->id}/image.webp";
        $item->update(['image_path' => $path]);
        Storage::disk('public')->put($path, 'image');

        $this->delete(route('admin.menus.destroy', $menu))->assertRedirect(route('admin.menus.index'));
        $this->assertDatabaseMissing('menus', ['id' => $menu->id]);
        $this->assertDatabaseMissing('menu_categories', ['id' => $category->id]);
        $this->assertDatabaseMissing('menu_items', ['id' => $item->id]);
        Storage::disk('public')->assertMissing($path);
        $this->assertDatabaseHas('organizations', ['id' => $this->a->id]);
        $this->assertDatabaseHas('menus', ['id' => $this->rb['menus']->id]);
    }

    public function test_smart_link_and_microsite_references_block_deletion(): void
    {
        $menu = $this->ra['menus'];
        $smart = $this->ra['smart-links'];
        $smart->update(['destination_type' => 'menu', 'destination_url' => route('menus.public', $menu->slug)]);
        $this->delete(route('admin.menus.destroy', $menu))->assertRedirect();
        $this->assertDatabaseHas('menus', ['id' => $menu->id]);
        $smart->update(['destination_type' => 'redirect', 'destination_url' => 'https://example.com']);
        $this->a->microsites()->first()->links()->create(['type' => 'link', 'label' => 'Menu', 'url' => route('menus.public', $menu->slug)]);
        $this->delete(route('admin.menus.destroy', $menu))->assertRedirect();
        $this->assertDatabaseHas('menus', ['id' => $menu->id]);
        $this->assertDatabaseCount('menu_deletion_audits', 0);
    }

    public function test_other_organization_member_cannot_delete_menu(): void
    {
        $menu = $this->rb['menus'];
        $this->delete(route('admin.menus.destroy', $menu))->assertNotFound();
        $this->assertDatabaseHas('menus', ['id' => $menu->id]);
        $this->assertDatabaseCount('menu_deletion_audits', 0);
    }

    public function test_failed_file_cleanup_is_recorded_for_recovery_after_database_commit(): void
    {
        $menu = $this->ra['menus'];
        $version = $menu->mediaVersions()->create(['mode' => 'images', 'status' => 'draft']);
        $path = "menu-pages/{$menu->id}/{$version->id}/one.webp";
        $version->pages()->create(['upload_token' => (string) Str::uuid(), 'image_path' => $path, 'width' => 2, 'height' => 2, 'file_size' => 1, 'sort_order' => 1]);
        $disk = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $disk->shouldReceive('path')->twice()->with('')->andReturn(Storage::disk('local')->path(''));
        $disk->shouldReceive('delete')->twice()->with($path)->andReturn(false, true);
        $disk->shouldReceive('exists')->times(3)->with($path)->andReturn(true, true, true);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        $audit = app(MenuDeletionService::class)->delete($menu, $this->client->id);
        $this->assertDatabaseMissing('menus', ['id' => $menu->id]);
        $this->assertSame([['disk' => 'local', 'path' => $path]], $audit->cleanup_paths);
        $this->assertNull($audit->cleaned_at);
        $retried = app(MenuDeletionService::class)->retryCleanup($audit);
        $this->assertSame([], $retried->cleanup_paths);
        $this->assertNotNull($retried->cleaned_at);
    }

    public function test_only_organization_admin_can_delete_permanently(): void
    {
        $this->role('organization_editor');
        $menu = $this->ra['menus'];
        $this->delete(route('admin.menus.destroy', $menu))->assertForbidden();
        $this->assertDatabaseHas('menus', ['id' => $menu->id]);
        $this->assertDatabaseCount('menu_deletion_audits', 0);
    }

    public function test_delete_action_is_in_configuration_modal_and_absent_from_media_manager(): void
    {
        $menu = $this->ra['menus'];
        $this->get(route('admin.menus.show', $menu))->assertOk()
            ->assertDontSee('data-menu-delete-dialog', false)
            ->assertDontSee('Eliminar menú');
        $response = $this->get(route('admin.menus.edit', $menu))->assertOk()
            ->assertSee('Crear otro menú')
            ->assertSee('data-menu-delete-open', false)
            ->assertSee('data-menu-delete-dialog', false)
            ->assertSee('data-menu-delete-form', false)
            ->assertSee('type="button" class="btn btn-danger" data-menu-delete-open', false)
            ->assertSee('>Estado', false);
        $html = $response->getContent();
        $settingsStart = strpos($html, 'class="menu-settings-form"');
        $settingsEnd = strpos($html, '</form>', $settingsStart);
        $dialogStart = strpos($html, 'data-menu-delete-dialog');
        $deleteFormStart = strpos($html, 'data-menu-delete-form');
        $this->assertNotFalse($settingsStart);
        $this->assertNotFalse($settingsEnd);
        $this->assertGreaterThan($settingsEnd, $dialogStart);
        $this->assertGreaterThan($dialogStart, $deleteFormStart);
    }
}
