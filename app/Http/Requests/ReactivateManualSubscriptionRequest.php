<?php

namespace App\Http\Requests;

class ReactivateManualSubscriptionRequest extends FoundationRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'confirm' => ['required', 'accepted'],
        ];
    }
}
