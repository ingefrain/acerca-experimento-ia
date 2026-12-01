<?php

namespace App\Jobs;

use App\Billing\MercadoPagoEventProcessor;
use App\Models\BillingEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessMercadoPagoEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;

    public int $timeout = 90;

    public function __construct(public int $eventId) {}

    public function handle(MercadoPagoEventProcessor $processor): void
    {
        $processor->process($this->eventId);
        $event = BillingEvent::withoutGlobalScopes()->find($this->eventId);
        if ($event?->status === 'failed') {
            $this->release(max(30, (int) now()->diffInSeconds($event->available_at, false)));
        }
    }
}
