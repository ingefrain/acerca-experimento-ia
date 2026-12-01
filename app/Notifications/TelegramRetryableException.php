<?php

namespace App\Notifications;

use RuntimeException;

final class TelegramRetryableException extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('notification_telegram_retryable_failure');
    }
}
