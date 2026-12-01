<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SafeMailChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        // Never send activation URLs to the log/failover mailer.
        if (! config('notifications.email_enabled') || ! in_array(config('mail.default'), ['smtp', 'array'], true)) {
            return;
        }

        try {
            app(MailChannel::class)->send($notifiable, $notification);
            if ($notification instanceof \App\Notifications\AppointmentCancelled) {
                $notification->record()->update(['cancellation_notice_status' => 'sent']);
            }
        } catch (Throwable) {
            Log::warning('notifications.delivery', ['channel' => 'mail', 'result' => 'delivery_failed']);
            // No transport exception, recipient, message body or credentials in failed_jobs.
            throw new RuntimeException('notification_mail_delivery_failed');
        }
    }
}
