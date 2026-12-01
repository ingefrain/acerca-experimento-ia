<?php

namespace App\Billing;

use App\Models\BillingOperation;
use App\Models\Organization;
use Illuminate\Support\Facades\Log;

class MercadoPagoPreapprovalPayloadDiagnostic
{
    public function inspectAndGuard(Organization $organization, BillingOperation $operation, array $payload): array
    {
        $email = (string) ($payload['payer_email'] ?? '');
        $knownIds = config('mercadopago.preapproval_diagnostic.known_ids', []);
        $otherValues = collect($payload)->except(['payer_email', 'card_token_id'])->flatten()->map(fn ($value) => (string) $value);
        $diagnostic = [
            'operation_id' => $operation->id,
            'payer_email_present' => $email !== '',
            'payer_email_length' => strlen($email),
            'payer_email_contains_at' => str_contains($email, '@'),
            'payer_email_is_numeric' => ctype_digit($email),
            'payer_email_domain_is_testuser' => str_ends_with(strtolower($email), '@testuser.com'),
            'payer_email_equals_main_account_id' => $email === ($knownIds['main_account'] ?? null),
            'payer_email_equals_test_seller_id' => $email === ($knownIds['test_seller'] ?? null),
            'payer_email_equals_buyer1_id' => $email === ($knownIds['buyer1'] ?? null),
            'payer_email_equals_api_buyer_id' => $email === ($knownIds['api_buyer'] ?? null),
            'payer_id_present' => array_key_exists('payer_id', $payload),
            'buyer_test_user_id_present' => array_key_exists('buyerTestUserId', $payload),
            'known_buyer_id_outside_payer_email' => $otherValues->intersect(array_values($knownIds))->isNotEmpty(),
            'card_token_id_present' => ! empty($payload['card_token_id']),
        ];

        Log::info('Mercado Pago sandbox preapproval payload precheck', $diagnostic);

        if (! $this->appliesTo($organization)) {
            return $diagnostic;
        }

        session()->flash('mercadopago_payload_debug', $diagnostic + [
            'payer_email' => $email,
            'preapproval_plan_id' => (string) ($payload['preapproval_plan_id'] ?? ''),
            'status' => (string) ($payload['status'] ?? ''),
            'back_url' => (string) ($payload['back_url'] ?? ''),
            'external_reference' => (string) ($payload['external_reference'] ?? ''),
            'reason' => (string) ($payload['reason'] ?? ''),
        ]);

        $expected = config('mercadopago.preapproval_diagnostic.expected_payer_email');
        if ($email !== $expected
            || ! $diagnostic['payer_email_contains_at']
            || $diagnostic['payer_email_is_numeric']
            || ! $diagnostic['payer_email_domain_is_testuser']
            || $diagnostic['payer_email_equals_main_account_id']
            || $diagnostic['payer_email_equals_test_seller_id']
            || $diagnostic['payer_email_equals_buyer1_id']
            || $diagnostic['payer_email_equals_api_buyer_id']
            || $diagnostic['payer_id_present']
            || $diagnostic['buyer_test_user_id_present']
            || $diagnostic['known_buyer_id_outside_payer_email']) {
            throw new BillingFailure('preapproval_payload_precheck_failed');
        }

        return $diagnostic;
    }

    private function appliesTo(Organization $organization): bool
    {
        $allowlist = array_map('strval', config('mercadopago.sandbox_organization_ids', []));

        return config('mercadopago.environment') === 'sandbox'
            && (int) config('mercadopago.preapproval_diagnostic.organization_id') === $organization->id
            && in_array((string) $organization->id, $allowlist, true);
    }
}
