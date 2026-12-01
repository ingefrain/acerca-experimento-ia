<?php

namespace App\Console\Commands;

use App\Services\CommercialCatalogInitializer;
use Illuminate\Console\Command;

class InitializeCommercialCatalog extends Command
{
    protected $signature = 'commercial:initialize-local';

    protected $description = 'Carga las seis soluciones MVP exclusivamente en PostgreSQL local acerca_dev';

    public function handle(): int
    {
        $connection = config('database.default');
        $settings = config("database.connections.$connection");
        if (! app()->environment('local') || $connection !== 'pgsql'
            || ! in_array($settings['host'] ?? null, ['localhost', '127.0.0.1', '::1'], true)
            || ($settings['database'] ?? null) !== 'acerca_dev' || ! empty($settings['url'])) {
            $this->error('Inicializador permitido sólo en entorno local, PostgreSQL acerca_dev, sin URL alternativa.');

            return self::FAILURE;
        }
        app(CommercialCatalogInitializer::class)->initialize();
        $this->info('Catálogo MVP inicializado: seis soluciones activas. Sin cambios en planes ni suscripciones.');

        return self::SUCCESS;
    }
}
