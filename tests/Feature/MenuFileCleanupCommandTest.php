<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuDeletionAudit;
use App\Models\Organization;
use App\Models\MenuMediaVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class MenuFileCleanupCommandTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->organization = Organization::create(['name' => 'Limpieza de prueba', 'slug' => 'limpieza-prueba']);
    }

    public function test_default_run_reports_pending_files_without_deleting_or_changing_the_audit(): void
    {
        $path = 'menu-pages/4101/5201/page.webp';
        Storage::disk('local')->put($path, 'page');
        $audit = $this->audit([['disk' => 'local', 'path' => $path]]);

        $this->artisan('menus:retry-file-cleanup')
            ->expectsOutputToContain('Auditorías pendientes: 1')
            ->expectsOutputToContain('Modo informativo')
            ->assertSuccessful();

        Storage::disk('local')->assertExists($path);
        $this->assertSame([['disk' => 'local', 'path' => $path]], $audit->fresh()->cleanup_paths);
        $this->assertNull($audit->fresh()->cleaned_at);
    }

    public function test_execute_removes_allowed_file_and_closes_its_audit(): void
    {
        $path = 'menu-pages/4101/5201/page.webp';
        Storage::disk('local')->put($path, 'page');
        $audit = $this->audit([['disk' => 'local', 'path' => $path]]);

        $this->artisan('menus:retry-file-cleanup', ['--execute' => true, '--id' => $audit->id])
            ->expectsOutputToContain('ELIMINADO  local:'.$path)
            ->assertSuccessful();

        Storage::disk('local')->assertMissing($path);
        $this->assertSame([], $audit->fresh()->cleanup_paths);
        $this->assertNotNull($audit->fresh()->cleaned_at);
    }

    public function test_missing_file_is_resolved_and_repeated_execution_is_idempotent(): void
    {
        $path = 'menu-pages/4101/5201/already-gone.webp';
        $audit = $this->audit([['disk' => 'local', 'path' => $path]]);

        $this->artisan('menus:retry-file-cleanup', ['--execute' => true, '--id' => $audit->id])
            ->expectsOutputToContain('YA AUSENTE  local:'.$path)
            ->assertSuccessful();
        $this->assertSame([], $audit->fresh()->cleanup_paths);

        $this->artisan('menus:retry-file-cleanup', ['--execute' => true, '--id' => $audit->id])
            ->expectsOutputToContain('Rutas pendientes: 0')
            ->assertSuccessful();
        $this->assertSame([], $audit->fresh()->cleanup_paths);
    }

    public function test_absolute_and_traversal_paths_are_rejected_without_touching_external_files(): void
    {
        $outside = tempnam(sys_get_temp_dir(), 'menu-cleanup-');
        file_put_contents($outside, 'keep');
        try {
            $audit = $this->audit([
                ['disk' => 'local', 'path' => '../outside.webp'],
                ['disk' => 'local', 'path' => str_replace('\\', '/', $outside)],
            ]);

            $this->artisan('menus:retry-file-cleanup', ['--execute' => true, '--id' => $audit->id])
                ->expectsOutputToContain('OMITIDA')
                ->assertFailed();

            $this->assertFileExists($outside);
            $this->assertSame('keep', file_get_contents($outside));
            $this->assertCount(2, $audit->fresh()->cleanup_paths);
        } finally {
            @unlink($outside);
        }
    }

    public function test_paths_for_a_menu_that_still_exists_are_not_removed(): void
    {
        $menu = $this->menu('menu-sigue-vivo');
        $path = "menu-pages/{$menu->id}/5201/page.webp";
        Storage::disk('local')->put($path, 'page');
        $audit = $this->audit([['disk' => 'local', 'path' => $path]], $menu->id);

        $this->artisan('menus:retry-file-cleanup', ['--execute' => true, '--id' => $audit->id])->assertFailed();

        Storage::disk('local')->assertExists($path);
        $this->assertCount(1, $audit->fresh()->cleanup_paths);
        $this->assertDatabaseHas('menus', ['id' => $menu->id]);
    }

    public function test_shared_file_referenced_by_another_menu_is_preserved(): void
    {
        $otherMenu = $this->menu('menu-que-comparte');
        $version = $otherMenu->mediaVersions()->create(['mode' => 'images', 'status' => 'draft']);
        $path = 'menu-pages/4101/5201/shared.webp';
        $version->pages()->create([
            'upload_token' => (string) str()->uuid(), 'image_path' => $path,
            'width' => 10, 'height' => 10, 'file_size' => 4,
        ]);
        Storage::disk('local')->put($path, 'shared');
        $audit = $this->audit([['disk' => 'local', 'path' => $path]]);

        $this->artisan('menus:retry-file-cleanup', ['--execute' => true, '--id' => $audit->id])->assertFailed();

        Storage::disk('local')->assertExists($path);
        $this->assertCount(1, $audit->fresh()->cleanup_paths);
        $this->assertDatabaseHas('menus', ['id' => $otherMenu->id]);
    }

    public function test_partial_failure_removes_only_successful_entries_and_keeps_failed_path_pending(): void
    {
        $first = 'menu-pages/4101/5201/first.webp';
        $second = 'menu-pages/4101/5201/second.webp';
        Storage::disk('local')->put($first, 'first');
        Storage::disk('local')->put($second, 'second');
        $audit = $this->audit([
            ['disk' => 'local', 'path' => $first],
            ['disk' => 'local', 'path' => $second],
        ]);
        $root = Storage::disk('local')->path('');
        $absolute = fn (string $path) => $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('path')->andReturnUsing(fn (string $path = '') => $path === '' ? $root : $absolute($path));
        $disk->shouldReceive('exists')->andReturnUsing(fn (string $path) => is_file($absolute($path)) || is_dir($absolute($path)));
        $disk->shouldReceive('delete')->andReturnUsing(function (string $path) use ($second, $absolute) {
            return $path === $second ? false : @unlink($absolute($path));
        });
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        $this->artisan('menus:retry-file-cleanup', ['--execute' => true, '--id' => $audit->id])
            ->expectsOutputToContain('FALLÓ  local:'.$second)
            ->assertFailed();

        $this->assertFileDoesNotExist($absolute($first));
        $this->assertFileExists($absolute($second));
        $this->assertSame([['disk' => 'local', 'path' => $second]], $audit->fresh()->cleanup_paths);
        $this->assertNull($audit->fresh()->cleaned_at);
    }

    public function test_id_option_limits_execution_to_the_selected_organization_audit(): void
    {
        $firstPath = 'menu-pages/4101/5201/first.webp';
        $secondPath = 'menu-pages/4201/5202/second.webp';
        Storage::disk('local')->put($firstPath, 'first');
        Storage::disk('local')->put($secondPath, 'second');
        $firstAudit = $this->audit([['disk' => 'local', 'path' => $firstPath]]);
        $secondOrg = Organization::create(['name' => 'Otra organización', 'slug' => 'otra-organizacion']);
        $secondAudit = $this->audit([['disk' => 'local', 'path' => $secondPath]], 4201, $secondOrg, 5202);

        $this->artisan('menus:retry-file-cleanup', ['--execute' => true, '--id' => $firstAudit->id])->assertSuccessful();

        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($secondPath);
        $this->assertSame([], $firstAudit->fresh()->cleanup_paths);
        $this->assertCount(1, $secondAudit->fresh()->cleanup_paths);
    }

    public function test_symbolic_link_to_outside_storage_is_rejected(): void
    {
        $path = 'menu-pages/4101/5201/link.webp';
        Storage::disk('local')->makeDirectory(dirname($path));
        $root = Storage::disk('local')->path('');
        $link = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
        $outside = tempnam(sys_get_temp_dir(), 'menu-link-');
        file_put_contents($outside, 'outside');
        if (! @symlink($outside, $link)) {
            @unlink($outside);
            $this->markTestSkipped('El sistema no permite crear enlaces simbólicos para esta prueba.');
        }
        $audit = $this->audit([['disk' => 'local', 'path' => $path]]);

        try {
            $this->artisan('menus:retry-file-cleanup', ['--execute' => true, '--id' => $audit->id])->assertFailed();
            $this->assertFileExists($outside);
            $this->assertSame('outside', file_get_contents($outside));
            $this->assertTrue(is_link($link));
            $this->assertCount(1, $audit->fresh()->cleanup_paths);
        } finally {
            @unlink($link);
            @unlink($outside);
        }
    }

    private function menu(string $slug): Menu
    {
        return Menu::create(['organization_id' => $this->organization->id, 'slug' => $slug, 'name' => 'Menú de prueba']);
    }

    private function audit(array $paths, int $menuId = 4101, ?Organization $organization = null, int $versionId = 5201): MenuDeletionAudit
    {
        return MenuDeletionAudit::create([
            'organization_id' => ($organization ?? $this->organization)->id,
            'menu_id' => $menuId,
            'menu_name' => 'Menú borrado',
            'menu_slug' => 'menu-borrado-'.$menuId,
            'snapshot' => ['versions' => [['id' => $versionId]], 'pdf_jobs' => []],
            'cleanup_paths' => $paths,
        ]);
    }
}
