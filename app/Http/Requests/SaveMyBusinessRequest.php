<?php

namespace App\Http\Requests;

use App\Rules\MexicanPhone;
use App\Tenancy\OrganizationContext;

class SaveMyBusinessRequest extends FoundationRequest
{
    public function rules(): array
    {
        $organization = app(OrganizationContext::class)->organization;

        return [
            'setup_modules' => ['prohibited'], 'setup_verifications' => ['prohibited'], 'setup_completed_at' => ['prohibited'],
            'name' => ['required', 'string', 'max:255'], 'slug' => ['prohibited'],
            'business_type' => ['nullable', 'string', 'max:255'], 'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', new MexicanPhone($organization->phone)], 'email' => ['nullable', 'email', 'max:255'], 'address' => ['nullable', 'string', 'max:2000'],
            'organization_id' => ['prohibited'], 'id' => ['prohibited'], 'is_active' => ['prohibited'], 'notes' => ['prohibited'],
            'plan_id' => ['prohibited'], 'status' => ['prohibited'], 'balance' => ['prohibited'], 'amount' => ['prohibited'], 'role' => ['prohibited'], 'source' => ['prohibited'],
        ];
    }
}
