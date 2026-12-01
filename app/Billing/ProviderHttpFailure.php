<?php

namespace App\Billing;

final class ProviderHttpFailure extends BillingFailure
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $endpoint,
        public readonly array $diagnostic,
    ) {
        parent::__construct($this->summary());
    }

    public function publicCode(): string
    {
        return 'provider_http_'.$this->httpStatus;
    }

    public function logContext(): array
    {
        return ['endpoint' => $this->endpoint, 'http_status' => $this->httpStatus] + $this->diagnostic;
    }

    private function summary(): string
    {
        $parts = [];
        foreach (['error', 'code', 'error_code', 'type', 'message', 'status', 'status_detail'] as $field) {
            if (isset($this->diagnostic[$field])) {
                $parts[] = $field.'='.$this->diagnostic[$field];
            }
        }
        if ($causes = $this->diagnostic['causes'] ?? []) {
            $parts[] = 'causes='.implode('|', array_map(
                fn (array $cause) => implode(':', array_filter([$cause['code'] ?? null, $cause['description'] ?? null])),
                $causes,
            ));
        }
        foreach (['details', 'errors'] as $group) {
            if (! $items = $this->diagnostic[$group] ?? []) {
                continue;
            }
            $summary = implode('|', array_map(
                fn (array $item) => implode(',', array_map(
                    fn (string $field, string $value) => $field.'='.$value,
                    array_keys($item),
                    array_values($item),
                )),
                $items,
            ));
            $parts[] = $group.'='.mb_substr($summary, 0, 180);
        }

        return substr($this->publicCode().($parts ? ':'.implode(';', $parts) : ''), 0, 500);
    }
}
