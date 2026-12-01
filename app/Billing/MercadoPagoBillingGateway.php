<?php

namespace App\Billing;

use Illuminate\Support\Facades\Http;
use Throwable;

class MercadoPagoBillingGateway implements BillingGateway
{
    private const BASE = 'https://api.mercadopago.com';

    public function createPlan(array $data, string $idempotencyKey): array
    {
        return $this->request('POST', '/preapproval_plan', $data, $idempotencyKey);
    }

    public function getPlan(string $id): array
    {
        return $this->request('GET', '/preapproval_plan/'.$this->id($id));
    }

    public function createSubscription(#[\SensitiveParameter] array $data, string $idempotencyKey): array
    {
        return $this->request('POST', '/preapproval', $data, $idempotencyKey);
    }

    public function getSubscription(string $id): array
    {
        return $this->request('GET', '/preapproval/'.$this->id($id));
    }

    public function updateSubscription(string $id, array $data, string $idempotencyKey): array
    {
        return $this->request('PUT', '/preapproval/'.$this->id($id), $data, $idempotencyKey);
    }

    public function createCheckoutOrder(array $data, string $idempotencyKey): array
    {
        $amount = $this->checkoutAmount($data['amount_cents'] ?? null);
        $externalReference = $this->checkoutText($data['external_reference'] ?? null, 64, 'invalid_external_reference');
        $concept = $this->checkoutText($data['concept'] ?? null, 255, 'invalid_checkout_concept');
        $returnUrl = $this->checkoutReturnUrl($data['return_url'] ?? null);
        $currency = $this->checkoutCurrency($data['currency'] ?? null);
        $payer = $this->checkoutPayer($data);
        $statementDescriptor = $this->statementDescriptor();

        $item = [
            'title' => $concept,
            'description' => $concept,
            'quantity' => 1,
            'unit_price' => $amount,
        ];

        $remote = $this->request('POST', '/v1/orders', [
            'type' => 'online',
            'total_amount' => $amount,
            'external_reference' => $externalReference,
            'processing_mode' => 'manual',
            'payer' => $payer,
            'items' => [$item],
            'config' => [
                'statement_descriptor' => $statementDescriptor,
                'online' => [
                    'success_url' => $returnUrl,
                    'failure_url' => $returnUrl,
                    'pending_url' => $returnUrl,
                ],
            ],
        ], $this->idempotencyKey($idempotencyKey), 'checkout_order_create');

        return $this->checkoutOrder($remote, $currency, true);
    }

    public function getCheckoutOrder(string $id): array
    {
        return $this->checkoutOrder($this->request('GET', '/v1/orders/'.$this->id($id)));
    }

    public function getAuthorizedPayment(string $id): array
    {
        return $this->request('GET', '/authorized_payments/'.$this->id($id));
    }

    public function getPayment(string $id): array
    {
        return $this->request('GET', '/v1/payments/'.$this->id($id));
    }

    public function findInvoiceByPayment(string $paymentId): array
    {
        return $this->request('GET', '/authorized_payments/search', ['payment_id' => $this->id($paymentId)]);
    }

    public function getAccount(): array
    {
        return $this->request('GET', '/users/me');
    }

    private function id(string $id): string
    {
        if (! preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/', $id)) {
            throw new BillingFailure('invalid_resource_id');
        }

        return $id;
    }

    private function idempotencyKey(string $key): string
    {
        if ($key === '' || strlen($key) > 128 || preg_match('/[\r\n]/', $key)) {
            throw new BillingFailure('invalid_idempotency_key');
        }

        return $key;
    }

    private function checkoutAmount(mixed $cents): string
    {
        if (! is_int($cents) || $cents <= 0) {
            throw new BillingFailure('invalid_checkout_amount');
        }

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function checkoutCurrency(mixed $currency): string
    {
        if ($currency !== 'MXN') {
            throw new BillingFailure('invalid_checkout_currency');
        }

        return $currency;
    }

    private function checkoutText(mixed $value, int $maximum, string $error): string
    {
        if (! is_string($value) || trim($value) === '' || mb_strlen($value) > $maximum || preg_match('/[\r\n]/', $value)) {
            throw new BillingFailure($error);
        }

        return trim($value);
    }

    private function checkoutReturnUrl(mixed $url): string
    {
        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false
            || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_USER) !== null
            || parse_url($url, PHP_URL_PASS) !== null) {
            throw new BillingFailure('invalid_checkout_return_url');
        }

        return $url;
    }

    private function checkoutPayer(array $data): array
    {
        $email = $data['payer_email'] ?? null;
        $environment = config('mercadopago.environment');
        if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 254) {
            throw new BillingFailure($environment === 'sandbox' ? 'sandbox_payer_email_invalid' : 'checkout_payer_email_invalid');
        }
        $email = trim($email);
        $isTestBuyer = str_ends_with(strtolower($email), '@testuser.com');
        if ($environment === 'sandbox' && ! $isTestBuyer) {
            throw new BillingFailure('sandbox_payer_email_invalid');
        }
        if ($environment === 'production' && $isTestBuyer) {
            throw new BillingFailure('production_payer_required');
        }

        return ['email' => $email];
    }

    private function statementDescriptor(): string
    {
        $value = config('mercadopago.statement_descriptor');
        if (! is_string($value)) {
            throw new BillingFailure('invalid_statement_descriptor');
        }
        $value = strtoupper(trim($value));
        if (preg_match('/\A[A-Z0-9 ]{1,13}\z/', $value) !== 1) {
            throw new BillingFailure('invalid_statement_descriptor');
        }

        return $value;
    }

    private function checkoutOrder(array $remote, ?string $expectedCurrency = null, bool $checkoutUrlRequired = false): array
    {
        foreach (['id', 'status', 'external_reference'] as $field) {
            if (! is_scalar($remote[$field] ?? null) || (string) $remote[$field] === '') {
                throw new BillingFailure('provider_invalid_response');
            }
        }
        if ($checkoutUrlRequired && (! is_string($remote['checkout_url'] ?? null)
            || filter_var($remote['checkout_url'], FILTER_VALIDATE_URL) === false)) {
            throw new BillingFailure('provider_invalid_response');
        }

        $amount = is_scalar($remote['total_amount'] ?? null) ? (string) $remote['total_amount'] : null;
        $currency = is_scalar($remote['currency'] ?? null) ? (string) $remote['currency'] : $expectedCurrency;

        return [
            'id' => (string) $remote['id'],
            'status' => (string) $remote['status'],
            'status_detail' => is_scalar($remote['status_detail'] ?? null) ? (string) $remote['status_detail'] : null,
            'checkout_url' => is_scalar($remote['checkout_url'] ?? null) ? (string) $remote['checkout_url'] : null,
            'external_reference' => (string) $remote['external_reference'],
            'amount' => $amount,
            'currency' => $currency,
            'payer' => $this->checkoutParty($remote['payer'] ?? null),
            'provider_account_id' => is_scalar($remote['user_id'] ?? null) ? (string) $remote['user_id'] : null,
            'live_mode' => is_bool($remote['live_mode'] ?? null) ? $remote['live_mode'] : null,
            'created_date' => is_scalar($remote['created_date'] ?? null) ? (string) $remote['created_date'] : null,
            'last_updated_date' => is_scalar($remote['last_updated_date'] ?? null) ? (string) $remote['last_updated_date'] : null,
            'transactions' => $this->checkoutTransactions($remote['transactions'] ?? null),
        ];
    }

    private function checkoutParty(mixed $party): ?array
    {
        if (! is_array($party)) {
            return null;
        }

        return array_filter([
            'id' => is_scalar($party['id'] ?? null) ? (string) $party['id'] : null,
            'email' => is_scalar($party['email'] ?? null) ? (string) $party['email'] : null,
        ], fn (mixed $value) => $value !== null);
    }

    private function checkoutTransactions(mixed $transactions): array
    {
        if (! is_array($transactions)) {
            return [];
        }

        $normalized = [];
        foreach (['payments', 'refunds', 'chargebacks'] as $type) {
            if (! is_array($transactions[$type] ?? null)) {
                continue;
            }
            foreach ($transactions[$type] as $transaction) {
                if (! is_array($transaction)) {
                    continue;
                }
                $item = [];
                foreach (['id', 'transaction_id', 'reference_id', 'status', 'status_detail', 'amount', 'paid_amount', 'confirmed_amount',
                    'date_created', 'date_updated', 'date_approved', 'date_last_updated'] as $field) {
                    if (is_scalar($transaction[$field] ?? null)) {
                        $item[$field] = (string) $transaction[$field];
                    }
                }
                if (is_array($transaction['payment_method'] ?? null)) {
                    $item['payment_method'] = array_filter([
                        'id' => is_scalar($transaction['payment_method']['id'] ?? null) ? (string) $transaction['payment_method']['id'] : null,
                        'type' => is_scalar($transaction['payment_method']['type'] ?? null) ? (string) $transaction['payment_method']['type'] : null,
                        'installments' => is_int($transaction['payment_method']['installments'] ?? null) ? $transaction['payment_method']['installments'] : null,
                    ], fn (mixed $value) => $value !== null);
                }
                $normalized[$type][] = $item;
            }
        }

        return $normalized;
    }

    private function request(
        string $method,
        string $path,
        #[\SensitiveParameter] array $data = [],
        ?string $key = null,
        ?string $capability = null,
    ): array {
        if ($method !== 'GET') app(\App\Services\SitePolicy::class)->assertPaymentMutationAllowed();
        if (! config('mercadopago.enabled') || ! config('mercadopago.access_token')) {
            throw new BillingFailure('gateway_disabled');
        }
        if (! in_array(config('mercadopago.environment'), ['sandbox', 'production'], true)) {
            throw new BillingFailure('invalid_environment');
        }
        if ($method !== 'GET' && config('mercadopago.environment') === 'production') {
            if ($capability !== 'checkout_order_create') {
                throw new BillingFailure('production_mutations_disabled');
            }
            if (config('mercadopago.checkout_enabled') !== true) {
                throw new BillingFailure('checkout_disabled');
            }
            if (config('mercadopago.credential_type') !== 'production'
                || ! preg_match('/\A[0-9]{1,100}\z/', (string) config('mercadopago.account_id'))) {
                throw new BillingFailure('production_not_configured');
            }
        }
        try {
            $client = Http::withToken(config('mercadopago.access_token'))->acceptJson()->asJson()
                ->withoutRedirecting()->connectTimeout(5)->timeout(15);
            if ($key) {
                $client = $client->withHeaders(['X-Idempotency-Key' => $key]);
            }
            // No automatic POST retries: a timeout may mean the resource was created.
            $response = $client->send($method, self::BASE.$path, [$method === 'GET' ? 'query' : 'json' => $data]);
        } catch (Throwable) {
            throw new BillingFailure('provider_transport_failure');
        }
        if (! $response->successful()) {
            throw new ProviderHttpFailure($response->status(), $path, $this->safeProviderError($response->json()));
        }
        if (! is_array($response->json())) {
            throw new BillingFailure('provider_invalid_response');
        }

        return $response->json();
    }

    private function safeProviderError(mixed $body): array
    {
        if (! is_array($body)) {
            return [];
        }
        $sensitiveValues = $this->sensitiveProviderValues($body);
        $safe = [];
        foreach (['error', 'code', 'error_code', 'type', 'message', 'status', 'status_detail'] as $field) {
            if (is_scalar($body[$field] ?? null)) {
                $safe[$field] = $this->safeProviderValue((string) $body[$field], $sensitiveValues);
            }
        }
        $causes = $body['cause'] ?? $body['causes'] ?? [];
        if (is_array($causes)) {
            foreach (array_slice($causes, 0, 5) as $cause) {
                if (! is_array($cause)) {
                    continue;
                }
                $item = [];
                foreach (['code', 'description'] as $field) {
                    if (is_scalar($cause[$field] ?? null)) {
                        $item[$field] = $this->safeProviderValue((string) $cause[$field], $sensitiveValues);
                    }
                }
                if ($item) {
                    $safe['causes'][] = $item;
                }
            }
        }
        foreach (['details', 'errors'] as $group) {
            $items = $this->safeProviderItems($body[$group] ?? null, $sensitiveValues);
            if ($items !== []) {
                $safe[$group] = $items;
            }
        }

        return $safe;
    }

    private function safeProviderItems(mixed $value, array $sensitiveValues): array
    {
        if (is_scalar($value)) {
            return [['message' => $this->safeProviderValue((string) $value, $sensitiveValues)]];
        }
        if (! is_array($value)) {
            return [];
        }

        $items = array_is_list($value) ? $value : [$value];
        $safe = [];
        foreach (array_slice($items, 0, 5) as $item) {
            if (is_scalar($item)) {
                $safe[] = ['message' => $this->safeProviderValue((string) $item, $sensitiveValues)];

                continue;
            }
            if (! is_array($item)) {
                continue;
            }

            $entry = [];
            foreach (['code', 'error', 'error_code', 'type', 'message', 'description', 'status', 'status_detail', 'field', 'path'] as $field) {
                if (is_scalar($item[$field] ?? null)) {
                    $entry[$field] = $this->safeProviderValue((string) $item[$field], $sensitiveValues);
                }
            }
            if ($entry !== []) {
                $safe[] = $entry;
            }
        }

        return $safe;
    }

    private function sensitiveProviderValues(array $data): array
    {
        $values = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $values = [...$values, ...$this->sensitiveProviderValues($value)];
            } elseif (is_scalar($value) && preg_match('/token|authorization|email|card|credential|secret|(?:checkout|ticket)_?url/i', (string) $key)) {
                $values[] = (string) $value;
            }
        }

        return array_values(array_filter(array_unique($values), fn (string $value) => strlen($value) >= 4));
    }

    private function safeProviderValue(string $value, array $sensitiveValues): string
    {
        $value = str_replace($sensitiveValues, '[redacted]', $value);
        $value = preg_replace('/[\r\n\t]+/', ' ', $value) ?? '';
        $value = preg_replace('/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i', '[redacted-email]', $value) ?? '';
        $value = preg_replace('/\bBearer\s+\S+/i', 'Bearer [redacted]', $value) ?? '';
        $value = preg_replace('/\b(?:TEST|APP_USR)-\S+/i', '[redacted-credential]', $value) ?? '';
        $value = preg_replace(
            '/\b(access[_-]?token|api[_-]?token|webhook[_-]?secret|api[_-]?secret|token|secret|credential|password|authorization)"?\s*[:=]\s*"?[^"\s,;}]+/i',
            '${1}=[redacted]',
            $value,
        ) ?? '';
        $value = preg_replace('/\b(card_token_id|card_token|authorization)\s*[:=]\s*\S+/i', '${1}=[redacted]', $value) ?? '';
        $value = preg_replace('/\b[a-f0-9]{20,}\b/i', '[redacted-opaque]', $value) ?? '';
        $value = preg_replace('/https?:\/\/\S+/i', '[redacted-url]', $value) ?? '';

        return mb_substr(trim($value), 0, 160);
    }
}
