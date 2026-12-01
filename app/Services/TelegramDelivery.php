<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Throwable;

/** Uses the existing durable cache/locks; no new outbox or schema. */
final class TelegramDelivery
{
    public function __construct(private readonly TelegramClient $client) {}

    public function send(string $eventKey, string $text): TelegramDeliveryResult
    {
        if (! config('notifications.telegram.enabled')) {
            return new TelegramDeliveryResult('disabled', 'channel_disabled');
        }
        $recipient = hash('sha256', 'acerca|'.config('notifications.telegram.bot_token').'|'.config('notifications.telegram.chat_id'));
        $key = 'telegram:delivery:'.hash('sha256', $recipient.'|'.$eventKey);
        try {
            $store = config('notifications.telegram.cache_store') ?: config('cache.default');
            $driver = config('cache.stores.'.$store.'.driver');
            if ($driver !== 'database' && ! (app()->environment('testing') && $driver === 'array')) {
                return new TelegramDeliveryResult('permanent_failure', 'durable_database_cache_required');
            }
            $cache = Cache::store($store);
            $lock = $cache->lock('telegram:claim:'.$recipient, 10);
            if (! $lock->get()) {
                return new TelegramDeliveryResult('retryable_failure', 'local_claim_busy', retryAfter: 10);
            }
            try {
                $state = $cache->get($key);
                if ($state !== null && (! is_array($state) || ! in_array($state['status'] ?? null, ['dispatch_started', 'accepted', 'uncertain', 'permanent_failure', 'disabled', 'retryable_failure'], true))) {
                    return new TelegramDeliveryResult('uncertain', 'delivery_state_invalid');
                }
                if (is_array($state) && $state['status'] !== 'retryable_failure') {
                    return new TelegramDeliveryResult('deduplicated', 'previous_'.$state['status']);
                }
                $now = now()->timestamp;
                if (is_array($state) && ($state['retry_at'] ?? 0) > $now) {
                    return new TelegramDeliveryResult('retryable_failure', 'retry_not_due', retryAfter: $state['retry_at'] - $now);
                }
                $windowKey = 'telegram:rate:'.$recipient.':'.intdiv($now, 60);
                $count = (int) $cache->get($windowKey, 0);
                $limit = max(1, min(20, (int) config('notifications.telegram.per_minute', 5)));
                if ($count >= $limit) {
                    return new TelegramDeliveryResult('retryable_failure', 'local_rate_limited', retryAfter: 60 - $now % 60);
                }
                // Persist before network I/O. A crash leaves an uncertain claim,
                // never an invitation to repeat a possibly accepted message.
                if (! $cache->forever($key, ['status' => 'dispatch_started', 'at' => $now])) {
                    return new TelegramDeliveryResult('retryable_failure', 'state_unavailable', retryAfter: 60);
                }
                if (! $cache->put($windowKey, $count + 1, 120)) {
                    return new TelegramDeliveryResult('uncertain', 'rate_state_unavailable');
                }
            } finally {
                $lock->release();
            }
        } catch (Throwable) {
            return new TelegramDeliveryResult('retryable_failure', 'state_unavailable', retryAfter: 60);
        }
        try {
            $result = $this->client->send($text);
        } catch (Throwable) {
            return new TelegramDeliveryResult('uncertain', 'acceptance_unknown');
        }
        try {
            $evidence = $result->evidence() + ['at' => now()->timestamp];
            if ($result->status === 'retryable_failure') {
                $evidence['retry_at'] = now()->timestamp + ($result->retryAfter ?? 60);
            }
            if (! $cache->forever($key, $evidence)) {
                return new TelegramDeliveryResult('uncertain', 'result_state_unavailable');
            }
        } catch (Throwable) {
            return new TelegramDeliveryResult('uncertain', 'result_state_unavailable');
        }
        return $result;
    }
}
