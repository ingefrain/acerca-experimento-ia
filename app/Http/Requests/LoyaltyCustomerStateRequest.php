<?php

namespace App\Http\Requests;

class LoyaltyCustomerStateRequest extends FoundationRequest
{
    public function rules(): array
    {
        return ['customer_ids' => ['required', 'array', 'min:1', 'max:100'], 'customer_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'is_active' => ['required', 'boolean'], 'confirmed' => ['accepted']];
    }
}
