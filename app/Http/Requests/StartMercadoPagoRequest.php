<?php

namespace App\Http\Requests;

class StartMercadoPagoRequest extends FoundationRequest
{
    public function rules(): array
    {
        return ['billing_plan_version_id' => ['required', 'integer'], 'payer_email' => ['required', 'email', 'max:255'],
            'card_token_id' => ['required', 'string', 'regex:/\A[a-zA-Z0-9_-]{10,200}\z/'], 'idempotency_key' => ['required', 'uuid'],
            'card_number' => ['prohibited'], 'cardNumber' => ['prohibited'], 'security_code' => ['prohibited'],
            'securityCode' => ['prohibited'], 'cvv' => ['prohibited']];
    }
}
