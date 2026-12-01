<?php

namespace App\Http\Requests;

class LoyaltyOperationRequest extends FoundationRequest
{
    public function rules(): array
    {
        return ['idempotency_key' => ['required', 'uuid'], 'confirmed_visit_id' => ['nullable', 'integer', 'min:1']];
    }
}
