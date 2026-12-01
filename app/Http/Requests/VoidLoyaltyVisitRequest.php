<?php

namespace App\Http\Requests;

class VoidLoyaltyVisitRequest extends FoundationRequest
{
    public function rules(): array
    {
        return ['void_reason' => ['required', 'string', 'max:500', 'regex:/\S/u']];
    }
}
