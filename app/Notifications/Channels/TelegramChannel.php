<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use App\Notifications\InternalAlert;
use App\Notifications\TelegramRetryableException;
use App\Services\TelegramDelivery;

class TelegramChannel
{
    public function __construct(private readonly TelegramDelivery $delivery) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! config('notifications.telegram.enabled')) {
            return;
        }

        if (! $notification instanceof InternalAlert || ! isset(InternalAlert::TITLES[$notification->event])) {
            Log::warning('notifications.delivery', ['channel' => 'telegram', 'result' => 'permanent_failure', 'code' => 'notification_not_allowed']);
            return;
        }
        $key = $notification->id ?? hash('sha256', implode('|', [$notification->event, $notification->recordId, $notification->organizationId]));
        $result = $this->delivery->send($key, $notification->toTelegram($notifiable));
        $context = ['channel' => 'telegram', 'result' => $result->status, 'code' => $result->code];
        if (in_array($result->status, ['accepted', 'deduplicated', 'disabled'], true)) {
            Log::info('notifications.delivery', $context);
        } else {
            Log::warning('notifications.delivery', $context);
        }
        if ($result->status === 'retryable_failure') {
            throw new TelegramRetryableException($result->retryAfter ?? 60);
        }
    }
}
