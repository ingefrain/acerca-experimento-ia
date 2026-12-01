<?php

namespace App\Services;

use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Direct Bot API transport. Never returns raw provider errors or request URLs. */
final class TelegramClient
{
    public function send(string $text): TelegramDeliveryResult
    {
        $config = config('notifications.telegram');
        if (! ($config['enabled'] ?? false)) {
            return new TelegramDeliveryResult('disabled', 'channel_disabled');
        }
        $token = $config['bot_token'] ?? null;
        $chat = (string) ($config['chat_id'] ?? '');
        $allowed = array_map('strval', ($config['allowed_chat_ids'] ?? []) ?: [$chat]);
        $connect = (int) ($config['connect_timeout'] ?? 3);
        $timeout = (int) ($config['timeout'] ?? 10);
        if (! is_string($token) || trim($token) === '' || preg_match('/[\s\/\?#]/', $token)
            || ! preg_match('/\A-?[1-9][0-9]{0,15}\z/', $chat) || ! in_array($chat, $allowed, true)
            || $connect < 1 || $connect > 10 || $timeout < $connect || $timeout > 15) {
            return new TelegramDeliveryResult('permanent_failure', 'configuration_invalid');
        }
        if (! mb_check_encoding($text, 'UTF-8') || trim($text) === '' || mb_strlen($text) > 4096) {
            return new TelegramDeliveryResult('permanent_failure', 'payload_invalid');
        }
        try {
            $response = Http::connectTimeout($connect)->timeout($timeout)->withoutRedirecting()->acceptJson()->asJson()
                ->post('https://api.telegram.org/bot'.$token.'/sendMessage', [
                    'chat_id' => $chat, 'text' => $text,
                    'link_preview_options' => ['is_disabled' => true], 'protect_content' => true,
                ]);
        } catch (ConnectionException $error) {
            $previous = $error->getPrevious();
            // A generic ConnectException also covers timeouts after transmission.
            $errno = $previous instanceof ConnectException ? ($previous->getHandlerContext()['errno'] ?? null) : null;
            return in_array($errno, [6, 7], true)
                ? new TelegramDeliveryResult('retryable_failure', 'connection_not_established', retryAfter: 60)
                : new TelegramDeliveryResult('uncertain', 'acceptance_unknown');
        } catch (Throwable) {
            return new TelegramDeliveryResult('uncertain', 'acceptance_unknown');
        }

        $body = $response->json();
        $explicitRejection = is_array($body) && ($body['ok'] ?? null) === false && is_int($body['error_code'] ?? null);
        $code = $explicitRejection ? $body['error_code'] : null;
        if ($response->successful() && is_array($body) && ($body['ok'] ?? null) === true) {
            $id = data_get($body, 'result.message_id');
            $returnedChat = data_get($body, 'result.chat.id');
            if (is_int($id) && $id > 0 && (is_string($returnedChat) || is_int($returnedChat)) && (string) $returnedChat === $chat) {
                return new TelegramDeliveryResult('accepted', 'provider_accepted', $id);
            }
            return new TelegramDeliveryResult('uncertain', 'response_incomplete_or_misdirected');
        }
        if ($explicitRejection && ($response->status() === 429 || $code === 429)) {
            $delay = data_get($body, 'parameters.retry_after');
            if (! is_int($delay) || $delay < 1 || $delay > 86400) {
                return new TelegramDeliveryResult('permanent_failure', 'rate_limit_parameters_invalid');
            }
            return new TelegramDeliveryResult('retryable_failure', 'provider_rate_limited', retryAfter: $delay);
        }
        if ($explicitRejection && $code >= 500) {
            return new TelegramDeliveryResult('retryable_failure', 'provider_rejected_temporarily', retryAfter: 60);
        }
        if (($response->status() >= 400 && $response->status() < 500) || ($explicitRejection && $code >= 400 && $code < 500)) {
            return new TelegramDeliveryResult('permanent_failure', 'provider_rejected');
        }
        // Invalid JSON, redirects and an unstructured 5xx do not prove non-delivery.
        return new TelegramDeliveryResult('uncertain', 'response_does_not_confirm_acceptance');
    }
}
