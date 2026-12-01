<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\MenuDeletionAudit;
use App\Models\MenuItem;
use App\Models\MenuPdfJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class MenuDeletionService
{
    public function delete(Menu $menu, int $actorId): MenuDeletionAudit
    {
        $audit = DB::transaction(function () use ($menu, $actorId) {
            $locked = Menu::query()->lockForUpdate()->findOrFail($menu->id);
            abort_unless((int) $locked->organization_id === (int) $menu->organization_id, 404);

            if (MenuPdfJob::where('menu_id', $locked->id)->whereIn('state', MenuPdfJob::ACTIVE)->exists()) {
                throw new ConflictHttpException('No se puede eliminar mientras haya una conversión PDF activa.');
            }

            $publicUrl = route('menus.public', $locked->slug);
            $publicPath = parse_url($publicUrl, PHP_URL_PATH) ?: '/m/'.$locked->slug;
            if (DB::table('smart_links')->where('destination_type', 'menu')->where(function ($q) use ($publicUrl, $publicPath) {
                $q->where('destination_url', $publicUrl)->orWhere('destination_url', $publicPath)
                    ->orWhere('destination_url', 'like', '%'.$publicPath.'%');
            })->exists() || DB::table('microsite_links')->where('url', 'like', '%'.$publicPath.'%')->exists()) {
                throw new ConflictHttpException('No se puede eliminar: hay un Smart Link o micrositio que apunta a este menú.');
            }

            $versions = $locked->mediaVersions()->with('pages')->lockForUpdate()->get();
            $jobs = MenuPdfJob::where('menu_id', $locked->id)->lockForUpdate()->get();
            $paths = [];
            $publicPaths = [];
            $jobDirectories = $jobs->filter(fn ($job) => Str::isUuid($job->id) && $job->directory === 'menu-pdf-jobs/'.$job->id)->pluck('directory')->all();
            foreach ($versions as $version) {
                foreach ($version->pages as $page) {
                    $path = $page->image_path;
                    if (!str_starts_with($path, "menu-pages/{$locked->id}/{$version->id}/")
                        && !collect($jobDirectories)->contains(fn ($dir) => str_starts_with($path, $dir.'/'))) {
                        throw new ConflictHttpException('No se puede eliminar: hay una página con una ruta de archivo no reconocida.');
                    }
                    $paths[] = ['disk' => 'local', 'path' => $path];
                }
                foreach ([$version->pdf_path, $version->pdf_thumbnail_path] as $path) if ($path) {
                    if (!collect($jobDirectories)->contains(fn ($dir) => str_starts_with($path, $dir.'/'))) {
                        throw new ConflictHttpException('No se puede eliminar: hay un derivado PDF con una ruta no reconocida.');
                    }
                    $paths[] = ['disk' => 'local', 'path' => $path];
                }
            }
            foreach ($jobs as $job) {
                if (!Str::isUuid($job->id) || $job->directory !== 'menu-pdf-jobs/'.$job->id) {
                    throw new ConflictHttpException('No se puede eliminar: hay un trabajo PDF con una ruta no reconocida.');
                }
                $paths[] = ['disk' => 'local', 'path' => $job->directory];
            }
            $items = MenuItem::query()->whereIn('menu_category_id', $locked->categories()->select('id'))->lockForUpdate()->get();
            foreach ($items as $item) if ($item->image_path) {
                if (!str_starts_with($item->image_path, "menu-items/{$item->id}/")) {
                    throw new ConflictHttpException('No se puede eliminar: hay una imagen de producto con una ruta no reconocida.');
                }
                $publicPaths[] = $item->image_path;
            }
            foreach ($publicPaths as $path) $paths[] = ['disk' => 'public', 'path' => $path];
            $paths = collect($paths)->unique(fn ($item) => $item['disk'].'|'.$item['path'])->values()->all();

            // Preserve completed/failed job history before removing its RESTRICT foreign keys.
            $snapshot = [
                'display_mode' => $locked->display_mode,
                'is_active' => $locked->is_active,
                'published_media_version_id' => $locked->published_media_version_id,
                'categories' => $locked->categories()->count(),
                'products' => $items->count(),
                'versions' => $versions->map(fn ($v) => [
                    'id' => $v->id, 'mode' => $v->mode, 'status' => $v->status,
                    'pages' => $v->pages->count(), 'pdf_pages' => $v->pdf_pages,
                    'conversion_state' => $v->conversion_state,
                ])->values()->all(),
                'pdf_jobs' => $jobs->map(fn ($j) => [
                    'id' => $j->id, 'state' => $j->state, 'attempts' => $j->attempts,
                    'total_pages' => $j->total_pages, 'completed_pages' => $j->completed_pages,
                    'created_at' => $j->created_at?->toIso8601String(),
                    'finished_at' => $j->finished_at?->toIso8601String(),
                    'source_deleted_at' => $j->source_deleted_at?->toIso8601String(),
                ])->values()->all(),
            ];
            $audit = MenuDeletionAudit::create([
                'organization_id' => $locked->organization_id, 'deleted_by' => $actorId,
                'menu_id' => $locked->id, 'menu_name' => $locked->name, 'menu_slug' => $locked->slug,
                'snapshot' => $snapshot, 'cleanup_paths' => $paths,
            ]);

            $jobs->each->delete();
            $versionIds = $versions->modelKeys();
            $categoryIds = $locked->categories()->pluck('id');
            DB::table('menu_items')->whereIn('menu_category_id', $categoryIds)->delete();
            DB::table('menu_categories')->where('menu_id', $locked->id)->delete();
            if ($versionIds) {
                DB::table('menu_media_pages')->whereIn('menu_media_version_id', $versionIds)->delete();
                $locked->newQuery()->whereKey($locked->id)->update(['published_media_version_id' => null]);
                DB::table('menu_media_versions')->whereIn('id', $versionIds)->where('menu_id', $locked->id)->delete();
            }
            $locked->delete();

            return $audit;
        });

        $this->retryCleanup($audit);
        return $audit->fresh();
    }

    public function retryCleanup(MenuDeletionAudit $audit): MenuDeletionAudit
    {
        return $this->retryCleanupWithReport($audit)['audit'];
    }

    /** @return array<int, array{entry: array, status: string, reason: ?string}> */
    public function inspectCleanup(MenuDeletionAudit $audit): array
    {
        $inspection = [];
        foreach ($audit->cleanup_paths ?? [] as $entry) {
            $reason = $this->cleanupProblem($audit, $entry);
            $inspection[] = [
                'entry' => is_array($entry) ? $entry : ['disk' => '', 'path' => (string) $entry],
                'status' => $reason === null ? 'eligible' : 'skipped',
                'reason' => $reason,
            ];
        }

        return $inspection;
    }

    /** @return array{audit: MenuDeletionAudit, deleted: array, already_missing: array, skipped: array, failed: array} */
    public function retryCleanupWithReport(MenuDeletionAudit $audit): array
    {
        $remaining = [];
        $report = ['deleted' => [], 'already_missing' => [], 'skipped' => [], 'failed' => []];

        foreach ($audit->cleanup_paths ?? [] as $entry) {
            $label = $this->entryLabel($entry);
            $reason = $this->cleanupProblem($audit, $entry);
            if ($reason !== null) {
                $remaining[] = $entry;
                $report['skipped'][] = ['entry' => $label, 'reason' => $reason];
                continue;
            }

            $diskName = $entry['disk'];
            $path = $entry['path'];
            $disk = Storage::disk($diskName);
            try {
                if (! $disk->exists($path)) {
                    $report['already_missing'][] = $label;
                    continue;
                }

                if ($this->isJobDirectory($diskName, $path)) {
                    $directoryProblem = $this->jobDirectoryProblem($disk, $path);
                    if ($directoryProblem !== null) {
                        $remaining[] = $entry;
                        $report['skipped'][] = ['entry' => $label, 'reason' => $directoryProblem];
                        continue;
                    }
                    $removed = $disk->deleteDirectory($path);
                } else {
                    $removed = $disk->delete($path);
                }

                if ($removed || ! $disk->exists($path)) {
                    $report['deleted'][] = $label;
                } else {
                    $remaining[] = $entry;
                    $report['failed'][] = ['entry' => $label, 'reason' => 'El almacenamiento no confirmó la eliminación.'];
                }
            } catch (\Throwable $exception) {
                $remaining[] = $entry;
                $report['failed'][] = ['entry' => $label, 'reason' => 'El almacenamiento produjo un error durante la eliminación.'];
                Log::warning('Menu deletion file cleanup failed.', ['audit_id' => $audit->id, 'disk' => $diskName, 'exception' => $exception::class]);
            }
        }

        $previous = $audit->cleanup_paths ?? [];
        if ($remaining !== $previous) {
            $audit->update(['cleanup_paths' => array_values($remaining), 'cleaned_at' => $remaining ? null : now()]);
        }
        if ($remaining) {
            Log::warning('Menu deletion completed with pending owned-file cleanup.', ['audit_id' => $audit->id, 'pending_count' => count($remaining)]);
        }

        $report['audit'] = $audit->fresh();

        return $report;
    }

    private function cleanupProblem(MenuDeletionAudit $audit, mixed $entry): ?string
    {
        if (! is_array($entry) || ! is_string($entry['disk'] ?? null) || ! is_string($entry['path'] ?? null)) {
            return 'La entrada de auditoría no tiene el formato esperado.';
        }
        $diskName = $entry['disk'];
        $path = $entry['path'];
        if (! in_array($diskName, ['local', 'public'], true) || ! $this->isSafeRelativePath($path)) {
            return 'La ruta no pertenece a una ubicación relativa permitida.';
        }
        if (Menu::withoutGlobalScopes()->whereKey($audit->menu_id)->exists()) {
            return 'El menú asociado todavía existe.';
        }

        if ($diskName === 'local') {
            if (preg_match('#\\Amenu-pages/([1-9][0-9]*)/([1-9][0-9]*)/(.+)\\z#', $path, $matches)) {
                $versionIds = collect($audit->snapshot['versions'] ?? [])->pluck('id')->map(fn ($id) => (int) $id)->all();
                if ((int) $matches[1] !== (int) $audit->menu_id || ! in_array((int) $matches[2], $versionIds, true)
                    || ! $this->safePathSegments($matches[3])) {
                    return 'La ruta de página no coincide con este menú ni con sus versiones auditadas.';
                }
            } elseif (preg_match('#\\Amenu-pdf-jobs/([0-9a-f-]{36})(?:/(.+))?\\z#i', $path, $matches)) {
                $jobIds = collect($audit->snapshot['pdf_jobs'] ?? [])->pluck('id')->map(fn ($id) => strtolower((string) $id))->all();
                if (! Str::isUuid($matches[1]) || ! in_array(strtolower($matches[1]), $jobIds, true)
                    || (isset($matches[2]) && ! $this->safePathSegments($matches[2]))) {
                    return 'La ruta del trabajo PDF no coincide con el historial auditado.';
                }
            } else {
                return 'La ruta local está fuera de los directorios administrados de menús.';
            }
        } elseif (preg_match('#\\Amenu-items/([1-9][0-9]*)/(.+)\\z#', $path, $matches)) {
            if (! $this->safePathSegments($matches[2]) || DB::table('menu_items')->where('id', $matches[1])->exists()) {
                return 'La imagen pertenece a un producto existente o la ruta no es válida.';
            }
        } else {
            return 'La ruta pública está fuera del directorio administrado de imágenes de productos.';
        }

        $pathProblem = $this->storagePathProblem($diskName, $path);
        if ($pathProblem !== null) {
            return $pathProblem;
        }

        return $this->isReferenced($diskName, $path) ? 'El archivo o directorio todavía está referenciado.' : null;
    }

    private function isReferenced(string $diskName, string $path): bool
    {
        if ($diskName === 'public') {
            return DB::table('menu_items')->where('image_path', $path)->exists()
                || DB::table('microsites')->where('logo_path', $path)->orWhere('cover_path', $path)->exists()
                || DB::table('loyalty_programs')->where('logo_path', $path)->exists();
        }

        if ($this->isJobDirectory('local', $path)) {
            return MenuPdfJob::where('directory', $path)->exists()
                || DB::table('menu_media_pages')->where('image_path', 'like', $path.'/%')->exists()
                || DB::table('menu_media_versions')->where(function ($query) use ($path) {
                    $query->where('pdf_path', $path)->orWhere('pdf_thumbnail_path', $path)
                        ->orWhere('pdf_path', 'like', $path.'/%')->orWhere('pdf_thumbnail_path', 'like', $path.'/%');
                })->exists();
        }

        return DB::table('menu_media_pages')->where('image_path', $path)->exists()
            || DB::table('menu_media_versions')->where('pdf_path', $path)->orWhere('pdf_thumbnail_path', $path)->exists();
    }

    private function storagePathProblem(string $diskName, string $path): ?string
    {
        try {
            $disk = Storage::disk($diskName);
            $root = realpath($disk->path(''));
            if ($root === false) {
                return 'No se pudo verificar la raíz del almacenamiento.';
            }
            $cursor = rtrim($root, '/\\');
            foreach (explode('/', $path) as $segment) {
                $cursor .= DIRECTORY_SEPARATOR.$segment;
                if (is_link($cursor)) {
                    return 'La ruta contiene un enlace simbólico.';
                }
                if (file_exists($cursor)) {
                    $resolved = realpath($cursor);
                    if ($resolved === false || ! $this->isWithinRoot($resolved, $root)) {
                        return 'La ruta resuelta sale de la raíz autorizada del almacenamiento.';
                    }
                }
            }
        } catch (\Throwable) {
            return 'No se pudo verificar la ruta en el almacenamiento.';
        }

        return null;
    }

    private function jobDirectoryProblem($disk, string $path): ?string
    {
        if (! $disk->exists($path)) {
            return null;
        }
        $absolute = $disk->path($path);
        if (! is_dir($absolute)) {
            return 'La ruta del trabajo no es un directorio.';
        }
        try {
            $root = realpath($disk->path(''));
            if ($root === false) {
                return 'No se pudo verificar la raíz del almacenamiento.';
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($iterator as $item) {
                if ($item->isLink()) {
                    return 'El directorio del trabajo contiene un enlace simbólico.';
                }
                $resolved = realpath($item->getPathname());
                if ($resolved === false || ! $this->isWithinRoot($resolved, $root)) {
                    return 'Un recurso del directorio sale de la raíz autorizada del almacenamiento.';
                }
            }
        } catch (\Throwable) {
            return 'No se pudo inspeccionar el directorio del trabajo.';
        }

        return null;
    }

    private function isWithinRoot(string $path, string $root): bool
    {
        $normalizedPath = str_replace('\\', '/', $path);
        $normalizedRoot = rtrim(str_replace('\\', '/', $root), '/').'/';
        if (PHP_OS_FAMILY === 'Windows') {
            $normalizedPath = strtolower($normalizedPath);
            $normalizedRoot = strtolower($normalizedRoot);
        }

        return str_starts_with($normalizedPath, $normalizedRoot);
    }

    private function isSafeRelativePath(string $path): bool
    {
        return $path !== '' && ! str_starts_with($path, '/') && ! str_contains($path, '\\')
            && ! str_contains($path, "\0") && ! preg_match('/^[A-Za-z]:/', $path)
            && $this->safePathSegments($path);
    }

    private function safePathSegments(string $path): bool
    {
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || ! preg_match('/^[A-Za-z0-9._-]+$/', $segment)) {
                return false;
            }
        }

        return true;
    }

    private function isJobDirectory(string $diskName, string $path): bool
    {
        return $diskName === 'local' && (bool) preg_match('#\\Amenu-pdf-jobs/[0-9a-f-]{36}\\z#i', $path);
    }

    private function entryLabel(mixed $entry): string
    {
        if (! is_array($entry)) {
            return '(entrada inválida)';
        }

        return (string) ($entry['disk'] ?? '?').':'.(string) ($entry['path'] ?? '(sin ruta)');
    }
}
