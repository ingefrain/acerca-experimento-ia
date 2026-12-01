<?php

namespace App\Http\Requests;

use App\Rules\MexicanPhone;
use App\Services\OrganizationSlugService;
use Illuminate\Validation\Rule;

class SaveOrganizationRequest extends FoundationRequest
{
    public function authorize(): bool
    {
        return $this->input('intent', 'details') !== 'slug' || (bool) $this->user()?->is_super_admin;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (! $this->route('organization') && blank($this->input('slug')) && filled($this->input('name'))) {
            $this->merge(['slug' => app(OrganizationSlugService::class)->generate((string) $this->input('name'))]);
        }
    }

    public function rules(): array
    {
        $organization = $this->route('organization');

        if ($organization && $this->input('intent', 'details') === 'slug') {
            return [
                'intent' => ['required', Rule::in(['slug'])],
                'slug' => ['required', 'string', 'alpha_dash', 'max:255', Rule::unique('organizations', 'slug')->ignore($organization->id)],
                'slug_change_confirmed' => ['required', 'accepted'],
            ];
        }

        return ($organization ? ['acquired_by' => ['prohibited'], 'acquisition_type' => ['prohibited']]
            : app(\App\Services\CommercialAcquisition::class)->rules($this->user())) + [
            'setup_modules' => ['prohibited'], 'setup_verifications' => ['prohibited'], 'setup_completed_at' => ['prohibited'],
            'intent' => ['nullable', Rule::in(['details'])],
            'name' => ['required', 'string', 'max:255'],
            'slug' => $organization
                ? ['prohibited']
                : ['required', 'string', 'alpha_dash', 'max:255', Rule::unique('organizations', 'slug')],
            'slug_change_confirmed' => ['prohibited'],
            'business_type' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', new MexicanPhone($organization?->phone)],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
