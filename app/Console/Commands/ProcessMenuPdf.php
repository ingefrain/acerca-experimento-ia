<?php

namespace App\Console\Commands;

use App\Services\MenuPdfJobs;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ProcessMenuPdf extends Command
{
    protected $signature = 'menus:process-pdf {--job= : Procesar solamente el trabajo PDF indicado} {--claimed : El trabajo fue reservado por el arranque local autorizado}';
    protected $description = 'Procesa como máximo un PDF; recupera trabajos y limpia temporales propios vencidos';

    public function handle(MenuPdfJobs $jobs): int
    {
        if (! config('menu_pdf.async_enabled')) return self::SUCCESS;
        $jobId = $this->option('job');
        $claimed = (bool) $this->option('claimed');
        if (($claimed && ! $jobId) || ($jobId && ! Str::isUuid($jobId))) return self::INVALID;
        ini_set('memory_limit', '128M');
        $jobs->runOne($jobId ?: null, $claimed);
        return self::SUCCESS;
    }
}
