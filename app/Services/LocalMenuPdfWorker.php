<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\MenuMediaVersion;
use App\Models\MenuPdfJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

final class LocalMenuPdfWorker
{
    public function isAvailable(Request $request): bool
    {
        if (PHP_OS_FAMILY !== 'Windows'
            || ! app()->environment('local')
            || ! in_array(config('acerca.site_mode'), ['production', 'demo'], true)
            || config('acerca.site_mode') === 'demo'
            || ! in_array(strtolower($request->getHost()), ['localhost', '127.0.0.1'], true)
            || $request->isSecure()
            || ! in_array(strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)), ['localhost', '127.0.0.1'], true)
            || config('database.default') !== 'pgsql'
            || config('database.connections.pgsql.database') !== 'acerca_dev'
            || ! in_array(config('database.connections.pgsql.host'), ['127.0.0.1', 'localhost', '::1'], true)
            || (string) config('database.connections.pgsql.port') !== '5432') {
            return false;
        }

        try {
            $identity = DB::connection('pgsql')->selectOne(
                'SELECT current_database() AS database, inet_server_addr() AS host, inet_server_port() AS port'
            );
        } catch (\Throwable) {
            return false;
        }

        return $identity
            && $identity->database === 'acerca_dev'
            && in_array($identity->host, ['127.0.0.1', '::1'], true)
            && (int) $identity->port === 5432
            && config('menu_pdf.async_enabled') === true;
    }

    public function launch(Menu $menu, string $jobId): array
    {
        $job = MenuPdfJob::where('menu_id', $menu->id)
            ->where('organization_id', $menu->organization_id)
            ->whereKey($jobId)
            ->firstOrFail();

        if ($job->state === 'failed' && $job->payload()['can_retry']) {
            try {
                app(MenuPdfJobs::class)->retry($menu, $job->id);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
                // Another tab may have performed the same retry; inspect the locked row below.
            }
        }

        return DB::transaction(function () use ($menu, $jobId) {
            $lockedMenu = Menu::query()->lockForUpdate()->findOrFail($menu->id);
            $job = MenuPdfJob::where('menu_id', $lockedMenu->id)
                ->where('organization_id', $lockedMenu->organization_id)
                ->whereKey($jobId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($job->state === 'processing') {
                if ($job->error_code !== 'local_launch_pending'
                    || $job->heartbeat_at?->gt(now()->subSeconds(30))) {
                    return $this->result($job, started: false, active: true);
                }

                [$workerBusy, $hostBusy] = $this->lockState();
                if ($workerBusy || $hostBusy) return $this->result($job, started: false, active: true);
                if ($job->attempts >= config('menu_pdf.max_attempts')) {
                    $job->update(['state' => 'failed', 'error_code' => 'launch_failed', 'finished_at' => now()]);
                    MenuMediaVersion::whereKey($job->version_id)->update(['conversion_state' => 'failed']);
                    return $this->result($job->fresh(), started: false, active: false);
                }

                // A claimed job with no worker lock or heartbeat is safe to reclaim.
                $job->update(['state' => 'queued', 'available_at' => now(), 'error_code' => null]);
                MenuMediaVersion::whereKey($job->version_id)->update(['conversion_state' => 'queued']);
            }

            if (! in_array($job->state, ['queued', 'retry_wait'], true)) {
                return $this->result($job, started: false, active: false);
            }
            if (! $job->expires_at?->isFuture()) {
                return $this->result($job, started: false, active: false);
            }
            if ($job->available_at?->isFuture()) {
                return $this->result($job, started: false, active: false, retryAt: $job->available_at->toIso8601String());
            }

            [$workerBusy, $hostBusy] = $this->lockState();
            if ($workerBusy || $hostBusy) return $this->result($job, started: false, active: true);

            $now = now();
            $job->update([
                'state' => 'processing', 'attempts' => $job->attempts + 1,
                'started_at' => $job->started_at ?: $now, 'heartbeat_at' => $now,
                'error_code' => 'local_launch_pending',
            ]);
            MenuMediaVersion::whereKey($job->version_id)->update([
                'conversion_state' => 'processing', 'conversion_started_at' => $now,
            ]);

            $this->startDetached($job->id);

            return $this->result($job->fresh(), started: true, active: true);
        });
    }

    /** @return array{0: bool, 1: bool} */
    private function lockState(): array
    {
        $disk = Storage::disk('local');
        $workerLock = $this->isLocked($disk->path('menu-pdf-worker.lock'));
        $hostLockPath = config('menu_pdf.host_lock');
        $hostLock = $hostLockPath ? $this->isLocked($hostLockPath) : null;
        abort_if($workerLock === null || $hostLock === null, 503, 'No se pudo comprobar el procesador PDF local.');

        return [$workerLock, $hostLock];
    }

    private function isLocked(string $path): ?bool
    {
        if (! is_file($path)) return false;
        $handle = @fopen($path, 'r+');
        if (! $handle) return null;
        $locked = ! @flock($handle, LOCK_EX | LOCK_NB);
        if (! $locked) @flock($handle, LOCK_UN);
        fclose($handle);

        return $locked;
    }

    private function startDetached(string $jobId): void
    {
        $systemRoot = getenv('SystemRoot') ?: 'C:\\Windows';
        $powershell = $systemRoot.'\\System32\\WindowsPowerShell\\v1.0\\powershell.exe';
        $script = base_path('scripts/start-menu-pdf-worker.ps1');
        $php = (string) config('menu_pdf.php');
        abort_unless(is_file($powershell) && is_file($script) && is_file($php), 503, 'No está disponible el procesador PDF local.');

        $process = new Process([
            $powershell, '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass',
            '-File', $script, '-JobId', $jobId, '-PhpPath', $php,
        ], base_path());
        $process->setTimeout(12);
        try {
            $process->mustRun();
        } catch (\Throwable) {
            abort(503, 'No se pudo iniciar el procesamiento PDF. Puedes volver a intentarlo.');
        }

        abort_unless(preg_match('/\A\d+\s*\z/', trim($process->getOutput())) === 1, 503, 'No se pudo confirmar el inicio del procesador PDF.');
    }

    private function result(MenuPdfJob $job, bool $started, bool $active, ?string $retryAt = null): array
    {
        return [
            'job' => $job->payload(),
            'started' => $started,
            'active' => $active,
            'retry_at' => $retryAt,
        ];
    }
}
