<?php

namespace App\Http\Requests;

use App\Models\Lead;
use App\Rules\MexicanPhone;
use Illuminate\Validation\Rule;

class StoreLeadRequest extends FoundationRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'business_name' => ['nullable', 'string', 'max:160'],
            'phone' => ['required', 'string', new MexicanPhone],
            'email' => ['nullable', 'email', 'max:160'],
            'city' => ['nullable', 'string', 'max:120'],
            'interested_service' => ['nullable', Rule::in(array_keys(Lead::SERVICES))],
            'message' => ['nullable', 'string', 'max:2000'],
            'consent' => ['accepted'],
            'company_website' => ['prohibited'],
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('landing').'#contacto';
    }
}
