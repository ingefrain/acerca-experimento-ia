<?php

namespace App\Console\Commands;

use Database\Seeders\LoyaltyCommercialCatalogSeeder;
use Illuminate\Console\Command;
use Throwable;

class InitializeLoyaltyCatalog extends Command
{
    protected $signature = 'commercial:initialize-loyalty {--confirm : Confirma la creación de definiciones ausentes} {--repair-local : Corrige sólo el plan Ilimitado local autorizado}';
    protected $description = 'Inicializa el catálogo de Fidelización sin crear organizaciones, contratos ni cargos';

    public function handle(): int
    {
        if (! $this->option('confirm')) {
            $this->error('Revisa el respaldo y los conflictos de catálogo antes de ejecutar con --confirm.');
            return self::FAILURE;
        }
        try {
            // This command is the explicit production authorization boundary.
            $seeder = new LoyaltyCommercialCatalogSeeder;
            $seeder->setCommand($this);
            $seeder->run((bool) $this->option('repair-local'), true);
        } catch (Throwable $error) {
            $this->error($error->getMessage());
            return self::FAILURE;
        }
        $this->info('Catálogo validado. Precios existentes y contratos conservados.');
        return self::SUCCESS;
    }
}
