<?php

namespace App\Billing;

use Illuminate\Http\Request;

class MercadoPagoSignature
{
    public function resourceId(Request $request): ?string
    {
        // PHP normalizes dots to underscores; read the original query, not input('data.id').
        $ids = [];
        foreach (explode('&', (string) $request->server('QUERY_STRING')) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            if (urldecode($key) === 'data.id') {
                $ids[] = urldecode($value);
            }
        }

        return count($ids) === 1 && preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/', $ids[0]) ? $ids[0] : null;
    }

    public function valid(Request $request, string $id): bool
    {
        return $this->verify($request, $id)['valid'];
    }

    /**
     * @return array{
     *     valid: bool,
     *     reason: string,
     *     diagnostic: array<string, bool|int|string|null|array<int, string>>
     * }
     */
    public function verify(Request $request, string $id): array
    {
        $secret = config('mercadopago.webhook_secret');
        $requestId = (string) $request->header('x-request-id', '');
        $signature = (string) $request->header('x-signature', '');
        $diagnostic = [
            'request_id_present' => $requestId !== '',
            'request_id_length' => strlen($requestId),
            'request_id_hash' => $requestId !== '' ? hash('sha256', $requestId) : null,
            'request_id_format_valid' => $requestId !== '' && preg_match('/\A[a-zA-Z0-9_-]{1,150}\z/', $requestId) === 1,
            'signature_present' => $signature !== '',
            'signature_length' => strlen($signature),
            'ts' => null,
            'received_v1_prefix' => null,
            'computed_v1_prefix' => null,
            'manifest_hash' => null,
            'manifest_pairs' => [],
            'matches_without_request_id' => null,
            'matches_with_received_request_id' => null,
            'matches_lowercase_id' => null,
            'matched_variant' => null,
            'signature_valid' => false,
        ];

        if (! $secret) {
            return $this->result(false, 'secret_missing', $diagnostic);
        }
        if ($signature === '') {
            return $this->result(false, 'signature_missing', $diagnostic);
        }
        if (strlen($signature) > 512) {
            return $this->result(false, 'signature_too_long', $diagnostic);
        }

        $parts = [];
        foreach (explode(',', $signature) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $key = trim($key);
            if (isset($parts[$key])) {
                return $this->result(false, 'signature_duplicate_part', $diagnostic);
            }
            $parts[$key] = trim($value);
        }

        $ts = $parts['ts'] ?? '';
        $received = $parts['v1'] ?? '';
        $diagnostic['ts'] = preg_match('/\A[0-9]{1,16}\z/', $ts) === 1 ? $ts : null;
        if (! preg_match('/\A[0-9]{1,16}\z/', $ts)) {
            return $this->result(false, 'signature_ts_invalid', $diagnostic);
        }
        if (! preg_match('/\A[a-f0-9]{64}\z/', $received)) {
            return $this->result(false, 'signature_v1_invalid', $diagnostic);
        }
        $diagnostic['received_v1_prefix'] = substr($received, 0, 12);

        $withoutRequestIdManifest = 'id:'.$id.';ts:'.$ts.';';
        $diagnostic['matches_without_request_id'] = hash_equals(
            hash_hmac('sha256', $withoutRequestIdManifest, $secret),
            $received,
        );
        if ($requestId !== '') {
            $withReceivedRequestIdManifest = 'id:'.$id.';request-id:'.$requestId.';ts:'.$ts.';';
            $diagnostic['matches_with_received_request_id'] = hash_equals(
                hash_hmac('sha256', $withReceivedRequestIdManifest, $secret),
                $received,
            );
        }
        if ($requestId === '') {
            return $this->result(false, 'request_id_missing', $diagnostic);
        }
        if (! $diagnostic['request_id_format_valid']) {
            return $this->result(false, 'request_id_invalid', $diagnostic);
        }

        // Official MP manifest. No short age cutoff: MP legitimately retries old events.
        $manifest = 'id:'.$id.';request-id:'.$requestId.';ts:'.$ts.';';
        $computed = hash_hmac('sha256', $manifest, $secret);
        $valid = hash_equals($computed, $received);
        $diagnostic['computed_v1_prefix'] = substr($computed, 0, 12);
        $diagnostic['manifest_hash'] = hash('sha256', $manifest);
        $diagnostic['manifest_pairs'] = ['id', 'request-id', 'ts'];
        if ($valid) {
            $diagnostic['matched_variant'] = 'original';
            $diagnostic['signature_valid'] = true;

            return $this->result(true, 'valid', $diagnostic);
        }

        $topic = data_get($request->json()->all(), 'type');
        if ($topic === 'order' && strtolower($id) !== $id) {
            $lowercaseManifest = 'id:'.strtolower($id).';request-id:'.$requestId.';ts:'.$ts.';';
            $lowercaseComputed = hash_hmac('sha256', $lowercaseManifest, $secret);
            $lowercaseValid = hash_equals($lowercaseComputed, $received);
            $diagnostic['matches_lowercase_id'] = $lowercaseValid;

            if ($lowercaseValid) {
                $diagnostic['computed_v1_prefix'] = substr($lowercaseComputed, 0, 12);
                $diagnostic['manifest_hash'] = hash('sha256', $lowercaseManifest);
                $diagnostic['matched_variant'] = 'lowercase';
                $diagnostic['signature_valid'] = true;

                return $this->result(true, 'valid', $diagnostic);
            }
        }

        return $this->result(false, 'hmac_mismatch', $diagnostic);
    }

    /**
     * @param  array<string, bool|int|string|null|array<int, string>>  $diagnostic
     * @return array{valid: bool, reason: string, diagnostic: array<string, bool|int|string|null|array<int, string>>}
     */
    private function result(bool $valid, string $reason, array $diagnostic): array
    {
        return compact('valid', 'reason', 'diagnostic');
    }
}
