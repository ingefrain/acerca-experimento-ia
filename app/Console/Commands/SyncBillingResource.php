<?php

namespace App\Console\Commands;

use App\Billing\BillingEventInbox;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SyncBillingResource extends Command
{
    protected $signature = 'billing:sync-resource {topic} {resource}';

    protected $description = 'Encola una nueva consulta de un recurso conocido para pruebas o reconciliación manual.';

    public function handle(BillingEventInbox $inbox): int
    {
        $topic = $this->argument('topic');
        $resource = $this->argument('resource');
        if (! in_array($topic, BillingEventInbox::TOPICS, true) || ! preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/', $resource)) {
            $this->error('Topic o identificador inválido.');

            return self::FAILURE;
        }
        $event = $inbox->receive($topic, $resource, 'reconcile:'.Str::uuid(), action: 'local.reconcile');
        $inbox->dispatch($event);
        $this->info('Evento de consulta creado: '.$event->id);

        return self::SUCCESS;
    }
}
