<?php

namespace App\Http\Requests;

use App\Services\LoyaltyCommercial;
use Illuminate\Validation\Rule;

class LoyaltyTierRequest extends FoundationRequest
{
    public function rules(): array
    {
        return ['tier' => ['required', Rule::in(array_keys(LoyaltyCommercial::TIERS))], 'confirmed' => ['accepted']];
    }
}
