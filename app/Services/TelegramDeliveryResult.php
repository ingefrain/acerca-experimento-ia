<?php

namespace App\Services;

final readonly class TelegramDeliveryResult
{
    public function __construct(
        public string $status,
        public string $code,
        public ?int $messageId = null,
        public ?int $retryAfter = null,
    ) {}

    public function evidence(): array
    {
        return array_filter([
            'status' => $this->status, 'code' => $this->code,
            'message_id' => $this->messageId, 'retry_after' => $this->retryAfter,
            'recipient_delivery_confirmed' => false,
        ], fn ($value) => $value !== null);
    }
}
