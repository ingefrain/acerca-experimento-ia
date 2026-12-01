<?php

namespace App\Console\Commands;

use App\Services\CommercialCatalogInitializer;
use Illuminate\Console\Command;
use Throwable;

class InitializeCommercialOffers extends Command
{
    protected $signature = 'commercial:initialize-offers {--confirm : Confirma inicializar ofertas y actualizar las definiciones anteriores aprobadas} {--trial : Inicializa también la oferta interna de prueba de 30 días} {--packages : Actualiza las cinco soluciones de Básico y verifica Pro sin modificarlo}';
    protected $description = 'Inicializa los nueve niveles de Fidelización, Menús y Agenda sin fixtures';

    public function handle(): int
    {
        if (! $this->option('confirm')) {
            $this->error('Revisa el catálogo y su respaldo antes de ejecutar con --confirm.');
            return self::FAILURE;
        }
        try {
            app(CommercialCatalogInitializer::class)->initializeOffers((bool) $this->option('packages'), true);
            if ($this->option('trial')) app(\App\Services\FreeTrial::class)->initializeOffer();
        } catch (Throwable $error) {
            $this->error($error->getMessage());
            return self::FAILURE;
        }
        $this->info('Nueve niveles validados según el catálogo aprobado. Contratos, cargos y pagos conservados.');
        return self::SUCCESS;
    }
}
