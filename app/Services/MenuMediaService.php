<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\MenuMediaPage;
use App\Models\MenuMediaVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MenuMediaService
{
    public function startDraft(Menu $menu, string $mode, int $userId): MenuMediaVersion
    {
        return DB::transaction(function () use ($menu, $mode, $userId) {
            $menu->newQuery()->lockForUpdate()->findOrFail($menu->id);
            app(MenuPdfJobs::class)->assertIdle($menu);
            $draft = $menu->mediaVersions()->where('status', 'draft')->where('mode', $mode)->latest('id')->first();
            if ($draft) {
                return $draft->load('pages');
            }

            abort_if($menu->mediaVersions()->where('status', 'draft')->exists(), 422, 'Hay un borrador de otra modalidad pendiente. Publícalo o continúa con él antes de cambiar de modalidad.');

            $draft = $menu->mediaVersions()->create(['mode' => $mode, 'status' => 'draft', 'created_by' => $userId]);
            $published = $menu->publishedMediaVersion()->with('pages')->first();
            if (! $published || $published->mode !== $mode) {
                $published = $menu->mediaVersions()->where('mode', $mode)->where('status', 'archived')->latest('published_at')->with('pages')->first();
            }
            if ($published && $published->mode === $mode) {
                $draft->forceFill([
                    'pdf_path' => $published->pdf_path,
                    'pdf_size' => $published->pdf_size,
                    'pdf_sha256' => $published->pdf_sha256,
                    'pdf_pages' => $published->pdf_pages,
                    'pdf_name' => $published->pdf_name, 'pdf_thumbnail_path' => $published->pdf_thumbnail_path,
                    'conversion_state' => $published->conversion_state, 'conversion_manifest' => $published->conversion_manifest,
                ])->save();
                foreach ($published->pages as $page) {
                    $draft->pages()->create([
                        'upload_token' => (string) Str::uuid(),
                        'image_path' => $page->image_path,
                        'width' => $page->width,
                        'height' => $page->height,
                        'file_size' => $page->file_size,
                        'sort_order' => $page->sort_order,
                    ]);
                }
            }

            return $draft->load('pages');
        });
    }

    public function publish(Menu $menu, MenuMediaVersion $version, bool $fromConversion = false): void
    {
        DB::transaction(function () use ($menu, $version, $fromConversion) {
            $menu = $menu->newQuery()->lockForUpdate()->findOrFail($menu->id);
            if (! $fromConversion) app(MenuPdfJobs::class)->assertIdle($menu);
            $version = $menu->mediaVersions()->lockForUpdate()->findOrFail($version->id);
            abort_unless($version->status === 'draft', 422, 'Este borrador ya no se puede publicar.');
            abort_if(in_array($version->mode, ['images', 'pdf'], true) && ! $version->pages()->exists()
                && ! ($version->mode === 'pdf' && $version->pdf_path && $version->pdf_pages && $version->conversion_state === null), 422, 'Agrega al menos una página antes de publicar.');
            if ($version->mode === 'pdf' && $version->conversion_state !== null) {
                $this->verifyPdfFiles($version);
            }
            abort_unless(in_array($version->mode, ['images', 'pdf'], true), 422);

            if ($menu->published_media_version_id) {
                $menu->mediaVersions()->whereKey($menu->published_media_version_id)->update(['status' => 'archived']);
            }
            $version->update(['status' => 'published', 'published_at' => now()]);
            $menu->update(['display_mode' => $version->mode, 'published_media_version_id' => $version->id]);
        });
    }

    public function isReady(MenuMediaVersion $version): bool
    {
        return match ($version->mode) {
            'images' => $version->pages()->exists(),
            'pdf' => $version->pages()->exists() || (bool) ($version->pdf_path && $version->pdf_pages && $version->conversion_state === null),
            default => false,
        };
    }

    public function verifyPdfFiles(MenuMediaVersion $version): void
    {
        $disk = Storage::disk('local');
        $manifest = $version->conversion_manifest;
        abort_unless(is_array($manifest) && count($manifest['pages'] ?? []) === $version->pdf_pages, 422, 'Faltan páginas procesadas.');
        abort_unless($version->hasPdfDerivatives(), 422, 'Faltan páginas procesadas.');
        $files = [$version->pdf_thumbnail_path => $manifest['thumbnail_sha256'] ?? null];
        $thumbnail = @getimagesize($disk->path($version->pdf_thumbnail_path));
        abort_unless($thumbnail && $thumbnail[2] === IMAGETYPE_WEBP && $thumbnail[0] <= config('menu_pdf.thumbnail_width')
            && (! isset($manifest['thumbnail_width']) || ($thumbnail[0] === $manifest['thumbnail_width'] && $thumbnail[1] === $manifest['thumbnail_height'])), 422, 'Miniatura inválida.');
        if ($version->pdf_path) $files[$version->pdf_path] = $version->pdf_sha256;
        $manifestPages = collect($manifest['pages'])->keyBy('file');
        $derivedDirectory = dirname($version->pdf_thumbnail_path).'/';
        foreach ($version->pages as $page) {
            $info = @getimagesize($disk->path($page->image_path));
            abort_unless($info && $info[2] === IMAGETYPE_WEBP && $info[0] === $page->width && $info[1] === $page->height
                && filesize($disk->path($page->image_path)) === $page->file_size, 422, 'Una página visual falta o cambió.');
            if (str_starts_with($page->image_path, $derivedDirectory)) {
                $expected = $manifestPages->get(basename($page->image_path));
                abort_unless($expected && $page->width === $expected['width'] && $page->height === $expected['height']
                    && $page->file_size === $expected['bytes']
                    && hash_equals($expected['sha256'], hash_file('sha256', $disk->path($page->image_path))), 422, 'Una página PDF no coincide con su conversión verificada.');
            }
        }
        foreach ($files as $path => $hash) {
            abort_unless($hash && $disk->exists($path) && hash_equals($hash, hash_file('sha256', $disk->path($path))), 422, 'Un archivo procesado falta o cambió. Vuelve a cargar el PDF.');
        }
    }

    public function hasChanges(Menu $menu, ?MenuMediaVersion $draft): bool
    {
        if (! $draft) return false;
        $published = $menu->publishedMediaVersion()->with('pages')->first();
        if (! $published) return $this->isReady($draft);
        if ($draft->mode !== $menu->display_mode || $draft->mode !== $published->mode) {
            return $this->isReady($draft);
        }
        $pages = fn (MenuMediaVersion $version) => $version->pages()->orderBy('sort_order')->orderBy('id')->get(['image_path', 'width', 'height', 'file_size'])->map(fn ($page) => [$page->image_path, $page->width, $page->height, $page->file_size])->all();
        if ($draft->mode === 'pdf') {
            return $draft->conversion_state !== $published->conversion_state
                || ($draft->conversion_manifest['dpi'] ?? null) !== ($published->conversion_manifest['dpi'] ?? null)
                || ($draft->conversion_manifest['quality'] ?? null) !== ($published->conversion_manifest['quality'] ?? null)
                || $draft->pdf_sha256 !== $published->pdf_sha256 || $draft->pdf_pages !== $published->pdf_pages || $draft->pdf_size !== $published->pdf_size
                || $pages($draft) !== $pages($published);
        }

        return $pages($draft) !== $pages($published);
    }

    public function publishProducts(Menu $menu): void
    {
        DB::transaction(function () use ($menu) {
            $menu = $menu->newQuery()->lockForUpdate()->findOrFail($menu->id);
            app(MenuPdfJobs::class)->assertIdle($menu);
            if ($menu->published_media_version_id) {
                $menu->mediaVersions()->whereKey($menu->published_media_version_id)->update(['status' => 'archived']);
            }
            $menu->update(['display_mode' => 'products', 'published_media_version_id' => null]);
        });
    }

    public function deleteImageIfUnreferenced(string $path): void
    {
        if (! MenuMediaPage::withoutGlobalScopes()->where('image_path', $path)->exists()
            && ! MenuMediaVersion::withoutGlobalScopes()->where('pdf_thumbnail_path', $path)->exists()) {
            Storage::disk('local')->delete($path);
        }
    }

    public function deletePdfIfUnreferenced(?string $path): void
    {
        if ($path && ! MenuMediaVersion::withoutGlobalScopes()->where('pdf_path', $path)->exists()) {
            Storage::disk('local')->delete($path);
        }
    }
}
