<?php

namespace App\Http\Requests;

use App\Rules\MexicanPhone;

class StoreLoyaltyCustomerRequest extends FoundationRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'regex:/\\S/u'],
            'phone' => ['required', 'string', 'max:40', new MexicanPhone],
        ];
    }
}
