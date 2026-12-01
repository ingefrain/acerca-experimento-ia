<?php

namespace App\Services;

use App\Models\{Menu, MenuMediaVersion, MenuMediaPage, MenuPdfJob};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;

class MenuPdfJobs
{
    public function enqueue(Menu $menu, int $sourceId, UploadedFile $file, string $token, string $policy, int $actor): MenuPdfJob
    {
        abort_unless(config('menu_pdf.async_enabled'), 503, 'La conversión PDF no está habilitada.');
        $hostLock = config('menu_pdf.host_lock');
        abort_if(! $hostLock || (PHP_OS_FAMILY !== 'Windows' && (! is_file($hostLock) || ! is_writable($hostLock))), 503, 'El control de recursos PDF no está preparado.');
        abort_if(config('menu_pdf.temporary_bytes') > config('menu_pdf.host_temporary_bytes') / 2, 503, 'Revisa la cuota temporal del conversor.');
        app(MenuPdfConverter::class)->validateUpload($file);
        return DB::transaction(function () use ($menu, $sourceId, $file, $token, $policy, $actor) {
            // Serializes admission across all organizations, including storage reservations.
            DB::table('menu_pdf_admission')->where('id', 1)->lockForUpdate()->firstOrFail();
            $menu = $menu->newQuery()->lockForUpdate()->findOrFail($menu->id);
            $source = $menu->mediaVersions()->findOrFail($sourceId);
            abort_unless(in_array($source->mode, ['images', 'pdf'], true), 404);
            if ($existing = MenuPdfJob::where('menu_id', $menu->id)->where('upload_token', $token)->first()) return $existing;
            abort_unless($source->status === 'draft' || ($policy === 'immediate' && $source->status === 'published' && (int)$menu->published_media_version_id === $source->id), 409, 'Esta versión ya no admite cargas.');
            $this->assertIdle($menu);
            abort_if($source->pages()->count() >= MenuUploadLimits::MAX_IMAGE_PAGES, 422, 'El menú ya alcanzó el máximo combinado de páginas. Quita una página antes de agregar un PDF.');
            $retained = MenuPdfJob::withoutGlobalScopes()->whereNull('source_deleted_at');
            abort_if((clone $retained)->count() >= config('menu_pdf.max_pending'), 429, 'La cola PDF está llena. Inténtalo más tarde.');
            abort_if((clone $retained)->where('organization_id', $menu->organization_id)->count() >= config('menu_pdf.max_per_organization'), 429, 'Tu organización alcanzó el límite de documentos pendientes.');
            abort_if((clone $retained)->where('menu_id', $menu->id)->count() >= config('menu_pdf.max_per_menu'), 429, 'Este menú alcanzó el límite de documentos temporales.');
            $reserve = config('menu_pdf.max_output_bytes') + 65*1024*1024 + (int)$file->getSize();
            abort_if((clone $retained)->sum('reserved_bytes') + $reserve > config('menu_pdf.temporary_bytes'), 429, 'El almacenamiento temporal está ocupado.');
            $disk = Storage::disk('local'); $disk->makeDirectory('menu-pdf-jobs');
            $free = disk_free_space($disk->path('menu-pdf-jobs'));
            abort_if($free === false || $free < max($reserve + (clone $retained)->sum('reserved_bytes'), config('menu_pdf.host_temporary_bytes')) + config('menu_pdf.minimum_free_bytes'), 507, 'No hay espacio suficiente para procesar el documento.');
            $id = (string)Str::uuid(); $directory = 'menu-pdf-jobs/'.$id;
            $version = $menu->mediaVersions()->create(['mode'=>'pdf', 'status'=>'draft', 'created_by'=>$actor,
                'conversion_state'=>'queued', 'conversion_token'=>$token, 'conversion_directory'=>$directory,
                'pdf_size'=>$file->getSize(), 'pdf_sha256'=>hash_file('sha256', $file->getPathname()),
                'pdf_name'=>mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 200)]);
            foreach ($source->pages()->orderBy('sort_order')->orderBy('id')->get() as $page) {
                $version->pages()->create([
                    'upload_token' => (string) Str::uuid(), 'image_path' => $page->image_path,
                    'width' => $page->width, 'height' => $page->height, 'file_size' => $page->file_size,
                    'sort_order' => $page->sort_order,
                ]);
            }
            $job = MenuPdfJob::create(['id'=>$id, 'organization_id'=>$menu->organization_id, 'menu_id'=>$menu->id,
                'version_id'=>$version->id, 'source_version_id'=>$sourceId, 'expected_published_id'=>$menu->published_media_version_id,
                'upload_token'=>$token, 'policy'=>$policy, 'state'=>'queued', 'directory'=>$directory, 'reserved_bytes'=>$reserve,
                'available_at'=>now(), 'expires_at'=>now()->addHours(config('menu_pdf.retention_hours'))]);
            if (! $file->storeAs($directory, 'original.pdf', 'local')) throw new \RuntimeException('Cannot store PDF');
            return $job->refresh();
        });
    }

    public function assertIdle(Menu $menu): void
    {
        abort_if(MenuPdfJob::where('menu_id', $menu->id)->whereIn('state', MenuPdfJob::ACTIVE)->exists(), 409, 'Hay un PDF pendiente. Puedes cerrar esta página y regresar después.');
    }

    public function retry(Menu $menu, string $id): MenuPdfJob
    {
        return DB::transaction(function () use ($menu, $id) {
            $menu->newQuery()->lockForUpdate()->findOrFail($menu->id);
            $job = MenuPdfJob::where('menu_id', $menu->id)->lockForUpdate()->findOrFail($id);
            abort_unless($job->payload()['can_retry'], 409, 'Este trabajo agotó sus reintentos o caducó.');
            $this->assertIdle($menu);
            abort_unless((int)$menu->mediaVersions()->max('id') === (int)$job->version_id, 409, 'Existe una versión posterior.');
            $job->update(['state'=>'retry_wait', 'available_at'=>now()->addSeconds(config('menu_pdf.backoff_seconds')), 'error_code'=>null]);
            $menu->mediaVersions()->whereKey($job->version_id)->update(['conversion_state'=>'retry_wait']);
            return $job;
        });
    }

    public function runOne(?string $targetJobId = null, bool $claimed = false): bool
    {
        if ($claimed && ! $targetJobId) return false;
        $disk = Storage::disk('local'); $disk->makeDirectory('menu-pdf-jobs');
        $lock = fopen($disk->path('menu-pdf-worker.lock'), 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) { if ($lock) fclose($lock); return false; }
        try {
            // A locally launched job is strictly scoped: do not run queue-wide
            // expiry/recovery maintenance for unrelated organizations.
            if (! $targetJobId) $this->maintain();
            $query = MenuPdfJob::withoutGlobalScopes();
            if ($targetJobId) $query->whereKey($targetJobId);
            if ($claimed) {
                $job = $query->where('state', 'processing')->where('error_code', 'local_launch_pending')->first();
            } else {
                $job = $query->whereIn('state', ['queued','retry_wait'])
                    ->where('available_at','<=',now())->where('expires_at','>',now())
                    ->when(! $targetJobId, fn ($query) => $query->orderBy('created_at'))->first();
            }
            if (! $job) return false;
            $job->update($claimed
                ? ['heartbeat_at'=>now(), 'error_code'=>null]
                : ['state'=>'processing', 'attempts'=>$job->attempts+1, 'started_at'=>$job->started_at ?: now(), 'heartbeat_at'=>now(), 'error_code'=>null]);
            $version = MenuMediaVersion::withoutGlobalScopes()->findOrFail($job->version_id);
            $version->update(['conversion_state'=>'processing', 'conversion_started_at'=>now()]);
            try {
                $details = app(MenuPdfConverter::class)->convertStored($job->directory, $version->pdf_sha256, function ($event) use ($job) {
                    if (isset($event['total'])) {
                        $pageCount = MenuMediaVersion::withoutGlobalScopes()->findOrFail($job->version_id)->pages()->count();
                        if ($pageCount + (int) $event['total'] > MenuUploadLimits::MAX_IMAGE_PAGES) {
                            throw new \RuntimeException('combined_page_limit');
                        }
                    }
                    $changes = ['heartbeat_at'=>now()];
                    if (isset($event['total'])) $changes['total_pages'] = $event['total'];
                    if (isset($event['current'])) $changes['current_page'] = $event['current'];
                    if (isset($event['completed'])) $changes['completed_pages'] = $event['completed'];
                    $job->update($changes);
                });
                $this->complete($job, $details);
                $this->removeSource($job->fresh());
            } catch (\Throwable $e) {
                // No exception text/tool output/source document data in logs or public errors.
                if ($job->fresh()->state === 'completed') return true; // Cleanup retries on next scheduler tick.
                $busy = $e->getMessage() === 'host_busy';
                $pageLimit = $e->getMessage() === 'combined_page_limit';
                $attempts = $busy ? max(0, $job->attempts-1) : $job->attempts;
                $state = $busy ? 'retry_wait' : 'failed';
                $job->update(['state'=>$state, 'attempts'=>$attempts, 'error_code'=>$busy ? null : ($pageLimit ? 'combined_page_limit' : 'conversion_failed'),
                    'available_at'=>now()->addSeconds($busy ? 15 : config('menu_pdf.backoff_seconds') * max(1, $attempts)), 'heartbeat_at'=>now()]);
                $version->update(['conversion_state'=>$state]);
            }
            return true;
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    private function complete(MenuPdfJob $job, array $details): void
    {
        DB::transaction(function () use ($job, $details) {
            $menu = Menu::withoutGlobalScopes()->lockForUpdate()->findOrFail($job->menu_id);
            $version = $menu->mediaVersions()->lockForUpdate()->findOrFail($job->version_id);
            if ((int)$menu->organization_id !== (int)$job->organization_id || $version->status !== 'draft'
                || (int)$menu->published_media_version_id !== (int)$job->expected_published_id
                || (int)$menu->mediaVersions()->max('id') !== (int)$version->id) throw new \RuntimeException('superseded');
            abort_if($version->pages()->count() + count($details['manifest']['pages']) > MenuUploadLimits::MAX_IMAGE_PAGES, 422, 'El menú excedería el máximo combinado de páginas.');
            $sortOrder = (int) $version->pages()->max('sort_order');
            foreach ($details['manifest']['pages'] as $index=>$page) {
                $version->pages()->create(['upload_token'=>(string)Str::uuid(), 'image_path'=>$job->directory.'/'.$page['file'],
                    'width'=>$page['width'], 'height'=>$page['height'], 'file_size'=>$page['bytes'], 'sort_order'=>$sortOrder+$index+1]);
            }
            // New conversions never make the temporary input a permanent version reference.
            $version->update(['pdf_path'=>null, 'pdf_upload_token'=>$job->upload_token, 'pdf_pages'=>$details['pages'],
                'pdf_thumbnail_path'=>$details['thumbnail'], 'conversion_manifest'=>$details['manifest'],
                'conversion_state'=>'ready', 'conversion_directory'=>null]);
            $version->unsetRelation('pages');
            app(MenuMediaService::class)->verifyPdfFiles($version);
            if ($job->policy === 'immediate') app(MenuMediaService::class)->publish($menu, $version, true);
            $menu->mediaVersions()->whereKey($job->source_version_id)->where('status','draft')->update(['status'=>'archived']);
            $job->update(['state'=>'completed', 'completed_pages'=>$details['pages'], 'total_pages'=>$details['pages'],
                'finished_at'=>now(), 'heartbeat_at'=>now(), 'error_code'=>null]);
        });
    }

    public function maintain(): void
    {
        // Do not reclaim files from a stopped/paused orphan while its renderer still owns the host slot.
        $path = config('menu_pdf.host_lock');
        if (! $path) return;
        $slot = @fopen($path, PHP_OS_FAMILY === 'Windows' ? 'c+' : 'r+');
        if (! $slot) return;
        if (! flock($slot, LOCK_EX | LOCK_NB)) { fclose($slot); return; }
        try { $this->maintainLocked(); }
        finally { flock($slot, LOCK_UN); fclose($slot); }
    }

    private function maintainLocked(): void
    {
        foreach (MenuPdfJob::withoutGlobalScopes()->where('state','processing')->where('heartbeat_at','<',now()->subSeconds(config('menu_pdf.timeout')+60))->get() as $job) {
            $state = $job->attempts < config('menu_pdf.max_attempts') ? 'retry_wait' : 'failed';
            $job->update(['state'=>$state, 'available_at'=>now()->addSeconds(config('menu_pdf.backoff_seconds')), 'error_code'=>'interrupted']);
            MenuMediaVersion::withoutGlobalScopes()->whereKey($job->version_id)->update(['conversion_state'=>$state]);
        }
        foreach (MenuPdfJob::withoutGlobalScopes()->whereNull('source_deleted_at')->where(function ($q) {
            $q->where('state','completed')->orWhere(fn ($q) => $q->where('state','<>','processing')->where('expires_at','<=',now()));
        })->get() as $job) {
            if ($job->state === 'completed') {
                try { $this->removeSource($job); }
                catch (\Throwable) { $job->update(['error_code'=>'cleanup_verification']); }
            }
            else {
                if ($this->safeDirectory($job) && ! MenuMediaPage::withoutGlobalScopes()->where('image_path','like',$job->directory.'/%')->exists()
                    && ! MenuMediaVersion::withoutGlobalScopes()->where('pdf_path','like',$job->directory.'/%')->exists()) {
                    if (! Storage::disk('local')->deleteDirectory($job->directory)) continue;
                    $job->update(['state'=>'expired', 'source_deleted_at'=>now(), 'error_code'=>'expired']);
                    MenuMediaVersion::withoutGlobalScopes()->whereKey($job->version_id)->update(['conversion_state'=>'failed']);
                }
            }
        }
        // A crash during upload can leave a UUID directory without a committed job.
        foreach (Storage::disk('local')->directories('menu-pdf-jobs') as $dir) {
            $id = basename($dir);
            if (Str::isUuid($id) && ! MenuPdfJob::withoutGlobalScopes()->whereKey($id)->exists()
                && ! is_link(Storage::disk('local')->path($dir))
                && filemtime(Storage::disk('local')->path($dir)) < now()->subHours(config('menu_pdf.retention_hours'))->timestamp
                && ! MenuMediaPage::withoutGlobalScopes()->where('image_path','like',$dir.'/%')->exists()
                && ! MenuMediaVersion::withoutGlobalScopes()->where('pdf_path','like',$dir.'/%')->orWhere('pdf_thumbnail_path','like',$dir.'/%')->exists()) Storage::disk('local')->deleteDirectory($dir);
        }
    }

    private function safeDirectory(MenuPdfJob $job): bool
    {
        return Str::isUuid($job->id) && $job->directory === 'menu-pdf-jobs/'.$job->id
            && ! is_link(Storage::disk('local')->path($job->directory));
    }

    private function removeSource(MenuPdfJob $job): void
    {
        if (! $this->safeDirectory($job)) return;
        $version = MenuMediaVersion::withoutGlobalScopes()->findOrFail($job->version_id);
        app(MenuMediaService::class)->verifyPdfFiles($version);
        $path = $job->directory.'/original.pdf';
        if (MenuMediaVersion::withoutGlobalScopes()->where('pdf_path',$path)->exists()
            || MenuPdfJob::withoutGlobalScopes()->where('directory',$job->directory)->whereKeyNot($job->id)->exists()) return;
        $disk = Storage::disk('local');
        if ($disk->exists($path) && ! $disk->delete($path)) return;
        foreach (['progress.json','progress.tmp','raster.png'] as $file) $disk->delete($job->directory.'/'.$file);
        $job->update(['source_deleted_at'=>now()]);
    }
}
