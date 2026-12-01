<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

abstract class FoundationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 20;

    public function __construct()
    {
        $this->locale('es');
        $this->onConnection(config('notifications.queue_connection'));
        $this->onQueue(config('notifications.queue'));
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function middleware(object $notifiable, string $channel): array
    {
        return array_filter([
            new Middleware\WithoutOrganizationContext,
            $channel === Channels\TelegramChannel::class ? new Middleware\RespectTelegramRetry : null,
        ]);
    }
}
