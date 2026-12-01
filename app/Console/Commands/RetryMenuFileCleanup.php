<?php

namespace App\Console\Commands;

use App\Models\MenuDeletionAudit;
use App\Services\MenuDeletionService;
use Illuminate\Console\Command;

class RetryMenuFileCleanup extends Command
{
    protected $signature = 'menus:retry-file-cleanup
        {--id= : Limitar a un ID de auditoría}
        {--execute : Ejecutar la limpieza de las rutas que pasen las validaciones}';

    protected $description = 'Inspeccionar y reintentar limpiezas de archivos pendientes registradas al eliminar menús';

    public function handle(MenuDeletionService $cleanup): int
    {
        $id = $this->option('id');
        if ($id !== null && (! ctype_digit((string) $id) || (int) $id < 1)) {
            $this->error('El ID de auditoría debe ser un entero positivo.');

            return self::FAILURE;
        }

        if ($id !== null) {
            $audit = MenuDeletionAudit::find((int) $id);
            if (! $audit) {
                $this->error('No existe esa auditoría de eliminación.');

                return self::FAILURE;
            }
            $audits = collect([$audit])->filter(fn (MenuDeletionAudit $record) => is_array($record->cleanup_paths) && $record->cleanup_paths !== []);
        } else {
            $audits = MenuDeletionAudit::query()->whereNotNull('cleanup_paths')->orderBy('id')->get()
                ->filter(fn (MenuDeletionAudit $record) => is_array($record->cleanup_paths) && $record->cleanup_paths !== []);
        }

        $plans = $audits->mapWithKeys(fn (MenuDeletionAudit $audit) => [$audit->id => $cleanup->inspectCleanup($audit)]);
        $pendingCount = $plans->sum(fn (array $entries) => count($entries));
        $this->line(sprintf('Auditorías pendientes: %d · Rutas pendientes: %d', $audits->count(), $pendingCount));
        foreach ($audits as $audit) {
            $this->line(sprintf('Auditoría #%d · Organización #%d · Menú #%d', $audit->id, $audit->organization_id, $audit->menu_id));
            foreach ($plans[$audit->id] as $plan) {
                $label = $this->label($plan['entry']);
                if ($plan['status'] === 'eligible') {
                    $this->line("  LISTA  {$label}");
                } else {
                    $this->warn("  OMITIDA  {$label} · {$plan['reason']}");
                }
            }
        }

        if (! $this->option('execute')) {
            $this->comment('Modo informativo: no se eliminó ningún archivo. Usa --execute para reintentar.');

            return $plans->flatten(1)->contains(fn (array $plan) => $plan['status'] === 'skipped') ? self::FAILURE : self::SUCCESS;
        }

        $hasIssues = false;
        foreach ($audits as $audit) {
            $result = $cleanup->retryCleanupWithReport($audit);
            foreach ($result['deleted'] as $entry) $this->info("ELIMINADO  {$entry}");
            foreach ($result['already_missing'] as $entry) $this->line("YA AUSENTE  {$entry}");
            foreach ($result['skipped'] as $entry) {
                $hasIssues = true;
                $this->warn("OMITIDA  {$entry['entry']} · {$entry['reason']}");
            }
            foreach ($result['failed'] as $entry) {
                $hasIssues = true;
                $this->error("FALLÓ  {$entry['entry']} · {$entry['reason']}");
            }
            $this->line(sprintf('Auditoría #%d · Rutas que permanecen: %d', $audit->id, count($result['audit']->cleanup_paths ?? [])));
        }

        return $hasIssues ? self::FAILURE : self::SUCCESS;
    }

    private function label(array $entry): string
    {
        return (string) ($entry['disk'] ?? '?').':'.(string) ($entry['path'] ?? '(sin ruta)');
    }
}
