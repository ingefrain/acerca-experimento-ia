<?php

namespace App\Http\Requests;

class UpdateOrganizationCheckoutBlockRequest extends FoundationRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('internal');
    }

    public function rules(): array
    {
        return [
            'mercadopago_checkout_blocked' => ['required', 'boolean'],
        ];
    }
}
