<?php

namespace App\Billing;

use App\Jobs\ProcessMercadoPagoEvent;
use App\Models\BillingEvent;
use Illuminate\Support\Facades\Log;
use Throwable;

class BillingEventInbox
{
    public const TOPICS = ['order', 'payment', 'subscription_authorized_payment', 'subscription_preapproval', 'subscription_preapproval_plan'];

    public function __construct(private ProviderScope $scope) {}

    public function receive(string $topic, string $resourceId, string $identity, ?string $eventId = null, ?string $action = null, array $metadata = []): BillingEvent
    {
        $key = hash('sha256', json_encode([$this->scope->attributes(), $topic, $resourceId, $identity]));
        $data = ['id' => $resourceId];
        if (is_string($metadata['external_reference'] ?? null)) {
            $data['external_reference'] = $metadata['external_reference'];
        }

        return BillingEvent::firstOrCreate(['deduplication_key' => $key], $this->scope->attributes() + [
            'provider_event_id' => $eventId, 'topic' => $topic, 'resource_id' => $resourceId, 'action' => $action,
            'payload' => array_filter(['type' => $topic, 'data' => $data, 'action' => $action,
                'application_id' => $metadata['application_id'] ?? null, 'user_id' => $metadata['user_id'] ?? null,
                'live_mode' => $metadata['live_mode'] ?? null], fn (mixed $value) => $value !== null),
            'status' => 'received', 'received_at' => now(), 'available_at' => now(),
        ]);
    }

    public function dispatch(BillingEvent $event): void
    {
        if (in_array($event->status, ['processed', 'ignored'], true)) {
            return;
        }
        try {
            $connection = config('mercadopago.queue_connection');
            if (in_array(config('queue.connections.'.$connection.'.driver'), ['sync', 'null', 'deferred', 'background', null], true)) {
                throw new BillingFailure('durable_queue_required');
            }
            ProcessMercadoPagoEvent::dispatch($event->id)->onConnection($connection)->onQueue(config('mercadopago.queue'))->afterCommit();
        } catch (Throwable) {
            // The inbox is durable; billing:retry-events recovers failed dispatches.
            Log::warning('billing.dispatch', ['event_id' => $event->id, 'result' => 'dispatch_failed']);
        }
    }
}
