<?php

namespace App\Notifications\Middleware;

use App\Notifications\TelegramRetryableException;

final class RespectTelegramRetry
{
    public function handle(object $job, callable $next): mixed
    {
        try {
            return $next($job);
        } catch (TelegramRetryableException $error) {
            $job->release(max(1, $error->retryAfter));
            return null;
        }
    }
}
