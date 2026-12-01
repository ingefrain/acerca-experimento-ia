<?php

namespace App\Console\Commands;

use App\Billing\BillingEventInbox;
use App\Billing\ProviderScope;
use App\Models\BillingEvent;
use Illuminate\Console\Command;

class RetryBillingEvents extends Command
{
    protected $signature = 'billing:retry-events {--limit=100}';

    protected $description = 'Encola eventos durables pendientes, fallidos o con lease vencido (sin consultar APIs).';

    public function handle(BillingEventInbox $inbox, ProviderScope $scope): int
    {
        $events = $scope->query(BillingEvent::withoutGlobalScopes())->whereIn('status', ['received', 'failed', 'processing'])
            ->where('available_at', '<=', now())->orderBy('id')->limit(max(1, min(1000, (int) $this->option('limit'))))->get();
        foreach ($events as $event) {
            $inbox->dispatch($event);
        }
        $this->info('Eventos enviados a la cola: '.$events->count());

        return self::SUCCESS;
    }
}
