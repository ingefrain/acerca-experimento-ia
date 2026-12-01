<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UploadMenuPageRequest;
use App\Http\Requests\UploadMenuPdfRequest;
use App\Models\Menu;
use App\Models\MenuMediaPage;
use App\Models\MenuMediaVersion;
use App\Services\ImageProcessor;
use App\Services\MenuMediaService;
use App\Services\LocalMenuPdfWorker;
use App\Services\MenuPdfConverter;
use App\Services\MenuUploadLimits;
use App\Services\PublicServiceUnavailable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class MenuMediaController extends Controller
{
    public function startDraft(Request $request, Menu $menu, MenuMediaService $media): JsonResponse
    {
        $validated = $request->validate(['mode' => ['required', 'in:images,pdf']]);
        $version = $media->startDraft($menu, $validated['mode'], (int) $request->user()->id);

        return response()->json($this->versionPayload($menu, $version, $media));
    }

    public function uploadPage(UploadMenuPageRequest $request, Menu $menu, int $version, ImageProcessor $processor): JsonResponse
    {
        $policy = $this->policy($request);
        $draft = $this->editableVersion($menu, $version, 'visual', $policy === 'immediate');
        $token = $request->validated('upload_token');
        if ($page = $draft->pages()->where('upload_token', $token)->first()) {
            $this->publishAfterImmediateChange($menu, $draft, $policy);
            return response()->json($this->pagePayload($menu, $draft->fresh(), $page->fresh(), true));
        }
        abort_if($draft->pages()->count() >= MenuUploadLimits::MAX_IMAGE_PAGES, 422, 'Un menú puede tener hasta '.MenuUploadLimits::MAX_IMAGE_PAGES.' páginas.');

        $directory = "menu-pages/{$menu->id}/{$draft->id}";
        $result = $processor->store($request->file('image'), $directory, 'image');
        try {
            $page = DB::transaction(function () use ($draft, $menu, $token, $result) {
                $lockedMenu = $menu->newQuery()->lockForUpdate()->findOrFail($menu->id);
                app(\App\Services\MenuPdfJobs::class)->assertIdle($lockedMenu);
                $locked = $draft->newQuery()->lockForUpdate()->findOrFail($draft->id);
                if ($existing = $locked->pages()->where('upload_token', $token)->first()) {
                    return $existing;
                }
                abort_unless(in_array($locked->mode, ['images', 'pdf'], true) && ($locked->status === 'draft' || ($locked->status === 'published' && $lockedMenu->published_media_version_id === $locked->id)), 409, 'Esta versión ya no está activa para edición.');
                abort_if($locked->pages()->count() >= MenuUploadLimits::MAX_IMAGE_PAGES, 422, 'Se alcanzó el máximo de páginas.');

                return $locked->pages()->create([
                    'upload_token' => $token,
                    'image_path' => $result['path'],
                    'width' => $result['width'],
                    'height' => $result['height'],
                    'file_size' => $result['bytes'],
                    'sort_order' => (int) $locked->pages()->max('sort_order') + 1,
                ]);
            });
            if ($page->image_path !== $result['path']) {
                Storage::disk('local')->delete($result['path']);
            }

            $draft->refresh();
            $this->publishAfterImmediateChange($menu, $draft, $policy);
            return response()->json($this->pagePayload($menu, $draft->fresh(), $page->fresh(), $page->image_path !== $result['path']), $page->image_path === $result['path'] ? 201 : 200);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($result['path']);
            throw $exception;
        }
    }

    public function replacePage(UploadMenuPageRequest $request, Menu $menu, int $version, int $page, ImageProcessor $processor, MenuMediaService $media): JsonResponse
    {
        $policy = $this->policy($request);
        $draft = $this->editableVersion($menu, $version, 'visual', $policy === 'immediate');
        $record = $draft->pages()->findOrFail($page);
        $token = $request->validated('upload_token');
        if ($record->upload_token === $token) {
            $this->publishAfterImmediateChange($menu, $draft, $policy);
            return response()->json($this->pagePayload($menu, $draft->fresh(), $record->fresh(), true));
        }
        $directory = "menu-pages/{$menu->id}/{$draft->id}";
        $result = $processor->store($request->file('image'), $directory, 'image');
        $old = $record->image_path;
        try {
            $duplicate = DB::transaction(function () use ($draft, $menu, $record, $result, $token) {
                $lockedMenu = $menu->newQuery()->lockForUpdate()->findOrFail($menu->id);
                app(\App\Services\MenuPdfJobs::class)->assertIdle($lockedMenu);
                $locked = $draft->newQuery()->lockForUpdate()->findOrFail($draft->id);
                abort_unless($locked->status === 'draft' || ($locked->status === 'published' && $lockedMenu->published_media_version_id === $locked->id), 409, 'Esta versión ya no está activa para edición.');
                $page = $locked->pages()->lockForUpdate()->findOrFail($record->id);
                if ($page->upload_token === $token) return true;
                abort_if($locked->pages()->where('upload_token', $token)->where('id', '<>', $page->id)->exists(), 422, 'Este archivo ya se usa en otra página.');
                $page->update(['upload_token' => $token, 'image_path' => $result['path'], 'width' => $result['width'], 'height' => $result['height'], 'file_size' => $result['bytes']]);

                return false;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($result['path']);
            throw $exception;
        }
        if ($duplicate) {
            Storage::disk('local')->delete($result['path']);
        } else {
            DB::afterCommit(fn () => $media->deleteImageIfUnreferenced($old));
        }
        $draft->refresh();
        $this->publishAfterImmediateChange($menu, $draft, $policy);

        return response()->json($this->pagePayload($menu, $draft->fresh(), $record->fresh(), $duplicate));
    }

    public function deletePage(Request $request, Menu $menu, int $version, int $page, MenuMediaService $media): JsonResponse
    {
        $policy = $this->policy($request);
        $draft = $this->editableVersion($menu, $version, 'visual', $policy === 'immediate');
        $record = $draft->pages()->findOrFail($page);
        $path = $record->image_path;
        DB::transaction(function () use ($draft, $menu, $record) {
            $lockedMenu = $menu->newQuery()->lockForUpdate()->findOrFail($menu->id);
            app(\App\Services\MenuPdfJobs::class)->assertIdle($lockedMenu);
            $locked = $draft->newQuery()->lockForUpdate()->findOrFail($draft->id);
            abort_unless($locked->status === 'draft' || ($locked->status === 'published' && $lockedMenu->published_media_version_id === $locked->id), 409, 'Esta versión ya no está activa para edición.');
            $locked->pages()->findOrFail($record->id)->delete();
            $locked->pages()->orderBy('sort_order')->orderBy('id')->get()->values()->each(fn ($item, $index) => $item->update(['sort_order' => $index + 1]));
        });
        DB::afterCommit(fn () => $media->deleteImageIfUnreferenced($path));
        $draft->refresh();
        $this->publishAfterImmediateChange($menu, $draft, $policy);

        $draft->refresh();
        return response()->json(['ok' => true, 'mode' => $draft->mode, 'status' => $draft->status, 'published' => $draft->status === 'published', 'pending_changes' => app(MenuMediaService::class)->hasChanges($menu, $draft->status === 'draft' ? $draft : null)]);
    }

    public function reorderPages(Request $request, Menu $menu, int $version): JsonResponse
    {
        $policy = $this->policy($request);
        $draft = $this->editableVersion($menu, $version, 'visual', $policy === 'immediate');
        $validated = $request->validate(['ids' => ['required', 'array', 'max:'.MenuUploadLimits::MAX_IMAGE_PAGES], 'ids.*' => ['required', 'integer', 'distinct']]);
        DB::transaction(function () use ($draft, $menu, $validated) {
            $lockedMenu = $menu->newQuery()->lockForUpdate()->findOrFail($menu->id);
            app(\App\Services\MenuPdfJobs::class)->assertIdle($lockedMenu);
            $locked = $draft->newQuery()->lockForUpdate()->findOrFail($draft->id);
            abort_unless($locked->status === 'draft' || ($locked->status === 'published' && $lockedMenu->published_media_version_id === $locked->id), 409, 'Esta versión ya no está activa para edición.');
            $expected = $locked->pages()->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
            $actual = array_map('intval', $validated['ids']);
            sort($expected);
            $comparison = $actual;
            sort($comparison);
            abort_unless($comparison === $expected, 422, 'La lista de páginas no coincide con este borrador.');
            foreach ($actual as $index => $id) {
                $locked->pages()->whereKey($id)->update(['sort_order' => $index + 1]);
            }
        });
        $draft->refresh();
        $this->publishAfterImmediateChange($menu, $draft, $policy);

        $draft->refresh();
        return response()->json(['ok' => true, 'mode' => $draft->mode, 'status' => $draft->status, 'published' => $draft->status === 'published', 'pending_changes' => app(MenuMediaService::class)->hasChanges($menu, $draft->status === 'draft' ? $draft : null)]);
    }

    public function uploadPdf(UploadMenuPdfRequest $request, Menu $menu, int $version, \App\Services\MenuPdfJobs $jobs): JsonResponse
    {
        $job = $jobs->enqueue($menu, $version, $request->file('pdf'), $request->validated('upload_token'), $this->policy($request), (int)$request->user()->id);
        return response()->json(['job'=>$job->payload()], 202);
    }

    public function pdfJob(Menu $menu): JsonResponse
    {
        $job = \App\Models\MenuPdfJob::where('menu_id', $menu->id)->latest('created_at')->latest('id')->first();
        if ($job && $job->payload()['consumer_stalled']) {
            $key = 'menu-pdf-consumer-stalled:'.$job->id;
            if (\Illuminate\Support\Facades\Cache::add($key, true, now()->addDay())) {
                \Illuminate\Support\Facades\Log::warning('Menu PDF job is waiting for a consumer', [
                    'job_id' => $job->id,
                    'menu_id' => $job->menu_id,
                    'organization_id' => $job->organization_id,
                    'state' => $job->state,
                    'attempts' => $job->attempts,
                    'created_at' => $job->created_at?->toIso8601String(),
                ]);
            }
        }
        return response()->json(['job'=>$job?->payload()])->header('Cache-Control', 'private, no-store');
    }

    public function launchPdf(Request $request, Menu $menu, string $job, LocalMenuPdfWorker $worker): JsonResponse
    {
        \Illuminate\Support\Facades\Gate::authorize('update', $menu);
        abort_unless($worker->isAvailable($request), 404);

        return response()->json($worker->launch($menu, $job), 202)
            ->header('Cache-Control', 'private, no-store');
    }

    public function retryPdf(Menu $menu, string $job, \App\Services\MenuPdfJobs $jobs): JsonResponse
    {
        return response()->json(['job'=>$jobs->retry($menu, $job)->payload()], 202);
    }

    public function publish(MenuMediaService $media, Menu $menu, int $version): JsonResponse
    {
        $draft = $this->ownedDraft($menu, $version);
        $media->publish($menu, $draft);

        return response()->json(['ok' => true, 'published' => true, 'mode' => $draft->mode, 'url' => route('menus.public', $menu->slug)]);
    }

    public function publishProducts(MenuMediaService $media, Menu $menu): JsonResponse
    {
        $media->publishProducts($menu);

        return response()->json(['ok' => true, 'mode' => 'products', 'url' => route('menus.public', $menu->slug)]);
    }

    public function previewImage(Menu $menu, int $version, int $page)
    {
        $draft = $this->ownedPreviewVersion($menu, $version);
        $record = $draft->pages()->findOrFail($page);
        abort_unless(Storage::disk('local')->exists($record->image_path), 404);

        return response()->file(Storage::disk('local')->path($record->image_path), ['Content-Type' => 'image/webp', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function thumbnail(Menu $menu, int $version)
    {
        $record = $this->ownedPreviewVersion($menu, $version, 'pdf');
        abort_unless($record->pdf_thumbnail_path && Storage::disk('local')->exists($record->pdf_thumbnail_path), 404);
        return response()->file(Storage::disk('local')->path($record->pdf_thumbnail_path), [
            'Content-Type' => 'image/webp', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function deletePdf(Request $request, Menu $menu, int $version, MenuMediaService $media): JsonResponse
    {
        $policy = $this->policy($request);
        $version = $this->editableVersion($menu, $version, 'pdf', $policy === 'immediate');
        abort_if($version->conversion_state === 'processing', 409, 'El PDF se está procesando.');
        $oldPath = $version->pdf_path;
        $isActivePublished = $version->status === 'published'
            && (int) $menu->published_media_version_id === (int) $version->id;

        $removed = DB::transaction(function () use ($menu, $version, $policy, $isActivePublished) {
            $lockedMenu = $menu->newQuery()->lockForUpdate()->findOrFail($menu->id);
            app(\App\Services\MenuPdfJobs::class)->assertIdle($lockedMenu);
            $locked = $version->newQuery()->lockForUpdate()->findOrFail($version->id);
            abort_unless($locked->status === 'draft' || ($locked->status === 'published' && (int) $lockedMenu->published_media_version_id === (int) $locked->id), 409, 'Esta versión ya no está activa para edición.');
            abort_if($locked->conversion_state === 'processing', 409, 'El PDF se está procesando.');
            $removed = ['pdf' => $locked->pdf_path, 'images' => $locked->pages()->pluck('image_path')->all()];
            if ($locked->pdf_thumbnail_path) $removed['images'][] = $locked->pdf_thumbnail_path;
            $locked->pages()->delete();
            $locked->update(['pdf_thumbnail_path' => null, 'pdf_name' => null, 'conversion_state' => null, 'conversion_manifest' => null, 'pdf_path' => null, 'pdf_upload_token' => null, 'pdf_size' => null, 'pdf_sha256' => null, 'pdf_pages' => null]);

            if ($policy === 'immediate' && $isActivePublished) {
                $locked->update(['status' => 'archived']);
                $lockedMenu->update(['display_mode' => 'products', 'published_media_version_id' => null]);
            }
            return $removed;
        });

        DB::afterCommit(function () use ($media, $removed) {
            $media->deletePdfIfUnreferenced($removed['pdf']);
            foreach ($removed['images'] as $path) $media->deleteImageIfUnreferenced($path);
        });
        $menu->refresh();
        $version->refresh();

        return response()->json([
            'ok' => true, 'deleted' => true, 'mode' => $version->mode, 'status' => $version->status,
            'published' => $policy === 'immediate' && $isActivePublished,
            'published_mode' => $menu->display_mode,
            'pending_changes' => $media->hasChanges($menu, $version->status === 'draft' ? $version : null),
            'pdf_pages' => null, 'pdf_size' => null,
        ]);
    }

    public function publicImage(string $slug, int $page, PublicServiceUnavailable $unavailable)
    {
        $menu = $this->publishedMenu($slug, ['images', 'pdf'], $unavailable);
        if ($menu instanceof \Illuminate\Http\Response) return $menu;
        $record = $menu->publishedMediaVersion->pages()->findOrFail($page);
        abort_unless(Storage::disk('local')->exists($record->image_path), 404);

        return response()->file(Storage::disk('local')->path($record->image_path), ['Content-Type' => 'image/webp', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=0, must-revalidate']);
    }

    public function publicPdf(string $slug, PublicServiceUnavailable $unavailable)
    {
        $menu = $this->publishedMenu($slug, 'pdf', $unavailable);
        if ($menu instanceof \Illuminate\Http\Response) return $menu;

        return $this->pdfResponse($menu->publishedMediaVersion, 'public, max-age=0, must-revalidate');
    }

    private function pdfResponse(MenuMediaVersion $version, string $cacheControl)
    {
        abort_unless($version->pdf_path && Storage::disk('local')->exists($version->pdf_path), 404);

        return response()->file(Storage::disk('local')->path($version->pdf_path), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="menu.pdf"',
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $cacheControl,
        ]);
    }

    private function publishedMenu(string $slug, string|array $mode, PublicServiceUnavailable $unavailable): Menu|\Illuminate\Http\Response
    {
        $menu = Menu::with(['organization.currentSubscription', 'publishedMediaVersion.pages'])->where('slug', $slug)->where('is_active', true)->firstOrFail();
        if (! app(\App\Services\SubscriptionStatusService::class)->canUseSolution($menu->organization, 'menu')) {
            return $unavailable->response();
        }
        abort_unless(in_array($menu->display_mode, (array) $mode, true) && $menu->published_media_version_id
            && $menu->publishedMediaVersion?->menu_id === $menu->id
            && $menu->publishedMediaVersion?->status === 'published'
            && $menu->publishedMediaVersion->mode === $menu->display_mode, 404);

        return $menu;
    }

    private function ownedDraft(Menu $menu, int $versionId, ?string $mode = null): MenuMediaVersion
    {
        $version = $menu->mediaVersions()->findOrFail($versionId);
        abort_unless($version->status === 'draft' && (! $mode || $version->mode === $mode), 404);

        return $version;
    }

    private function editableVersion(Menu $menu, int $versionId, string $mode, bool $allowPublished): MenuMediaVersion
    {
        app(\App\Services\MenuPdfJobs::class)->assertIdle($menu);
        $version = $menu->mediaVersions()->findOrFail($versionId);
        $draft = $version->status === 'draft';
        $activePublished = $allowPublished && $version->status === 'published'
            && (int) $menu->published_media_version_id === (int) $version->id;
        $modeMatches = $mode === 'visual' ? in_array($version->mode, ['images', 'pdf'], true) : $version->mode === $mode;
        abort_unless($modeMatches && ($draft || $activePublished), 404);

        return $version;
    }

    private function ownedPreviewVersion(Menu $menu, int $versionId, ?string $mode = null): MenuMediaVersion
    {
        $version = $menu->mediaVersions()->findOrFail($versionId);
        $visible = $version->status === 'draft'
            || ($version->status === 'published' && (int) $menu->published_media_version_id === (int) $version->id);
        abort_unless($visible && (! $mode || $version->mode === $mode), 404);

        return $version;
    }

    private function policy(Request $request): string
    {
        return $request->validate(['policy' => ['sometimes', 'in:immediate,draft']])['policy'] ?? 'draft';
    }

    private function publishAfterImmediateChange(Menu $menu, MenuMediaVersion $version, string $policy): void
    {
        if ($policy === 'immediate' && $version->status === 'draft' && app(MenuMediaService::class)->isReady($version)) {
            app(MenuMediaService::class)->publish($menu, $version);
            // Publication updates the menu pointer in the database. Keep the response
            // payload in sync so the editor reports the newly published version.
            $menu->refresh();
        }
    }

    private function versionPayload(Menu $menu, MenuMediaVersion $version, ?MenuMediaService $media = null): array
    {
        $version->loadMissing('pages');
        $media ??= app(MenuMediaService::class);
        return [
            'id' => $version->id, 'mode' => $version->mode, 'status' => $version->status,
            'pdf_pages' => $version->pdf_pages, 'pdf_size' => $version->pdf_size,
            'pdf_name' => $version->pdf_name, 'conversion_state' => $version->conversion_state,
            'thumbnail_url' => $version->pdf_thumbnail_path ? route('admin.menus.media.thumbnail', [$menu, $version]) : null,
            'pages' => $version->pages->map(fn ($page) => $this->pagePayload($menu, $version, $page))->values(),
            'published' => $version->status === 'published' && (int) $menu->published_media_version_id === (int) $version->id,
            'pending_changes' => $media?->hasChanges($menu, $version->status === 'draft' ? $version : null) ?? false,
            'ready' => $media?->isReady($version) ?? ($version->mode === 'images' ? $version->pages->isNotEmpty() : (bool) ($version->pdf_path && $version->pdf_pages)),
        ];
    }

    private function pagePayload(Menu $menu, MenuMediaVersion $version, MenuMediaPage $page, bool $duplicate = false): array
    {
        return [
            'id' => $page->id, 'version_id' => $version->id, 'upload_token' => $page->upload_token, 'sort_order' => $page->sort_order,
            'width' => $page->width, 'height' => $page->height, 'file_size' => $page->file_size,
            'url' => route('admin.menus.media.preview-image', [$menu, $version, $page]), 'duplicate' => $duplicate,
            'mode' => $version->mode, 'status' => $version->status,
            'published' => $version->status === 'published' && (int) $menu->published_media_version_id === (int) $version->id,
            'pending_changes' => app(MenuMediaService::class)->hasChanges($menu, $version->status === 'draft' ? $version : null),
        ];
    }
}
