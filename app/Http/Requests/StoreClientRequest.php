<?php

namespace App\Http\Requests;

use App\Rules\MexicanPhone;
use App\Rules\UnusedUserEmail;
use App\Services\OrganizationSlugService;
use Illuminate\Validation\Rule;

class StoreClientRequest extends FoundationRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('commercial-action', 'admin.clients.store');
    }

    public function rules(): array
    {
        $rules = app(\App\Services\CommercialAcquisition::class)->rules($this->user()) + [
            'trial_offer_plan_id' => ['exclude_unless:onboarding_mode,trial', 'required', 'integer', Rule::exists('plans', 'id')->where(fn ($q) => $q->where('is_active', true)->where('currency', 'MXN')->where('billing_interval', 'monthly')->where('price', '>', 0))],
            'onboarding_mode' => ['required', Rule::in($this->user()->is_super_admin ? ['trial', 'administrative'] : ['trial'])],
            'organization' => ['required', 'array:name,slug,business_type,contact_name,phone,email,address,is_active'],
            'organization.name' => ['required', 'string', 'max:255'],
            'organization.slug' => ['required', 'alpha_dash', 'max:255', 'unique:organizations,slug'],
            'organization.business_type' => ['nullable', 'string', 'max:255'],
            'organization.contact_name' => ['nullable', 'string', 'max:255'],
            'organization.phone' => ['nullable', 'string', new MexicanPhone],
            'use_business_email' => ['sometimes', 'boolean'],
            'organization.email' => ['required_if:use_business_email,1', 'nullable', 'email', 'max:255'],
            'organization.address' => ['nullable', 'string', 'max:2000'],
            'organization.is_active' => ['required', 'boolean'],
            'branch' => ['required', 'array:enabled,name,slug,address,phone,email'],
            'branch.enabled' => ['required', 'boolean'],
            'branch.name' => ['exclude_unless:branch.enabled,1', 'required', 'string', 'max:255'],
            'branch.slug' => ['exclude_unless:branch.enabled,1', 'required', 'alpha_dash', 'max:255'],
            'branch.address' => ['nullable', 'string', 'max:2000'],
            'branch.phone' => ['nullable', 'string', new MexicanPhone], 'branch.email' => ['nullable', 'email', 'max:255'],
            'user' => ['required', 'array:name,email,is_active'],
            'user.name' => ['required', 'string', 'max:255'], 'user.email' => ['bail', 'required', 'email', 'max:255', new UnusedUserEmail],
            'user.is_active' => ['required', 'boolean'],
            'subscription' => ['required', 'array:plan_id,status,starts_at,renews_at'],
            'subscription.plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'subscription.status' => ['required', Rule::in(['trial', 'active'])],
            'subscription.starts_at' => ['required', 'date_format:Y-m-d'],
            'subscription.renews_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:subscription.starts_at'],
            'subscription.ends_at' => ['prohibited'],
            'charge' => ['required', 'array:enabled,amount,due_date,concept'],
            'charge.enabled' => ['required', 'boolean'],
            'charge.amount' => ['exclude_unless:charge.enabled,1', 'required', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'],
            'charge.due_date' => ['exclude_unless:charge.enabled,1', 'required', 'date_format:Y-m-d'],
            'charge.concept' => ['exclude_unless:charge.enabled,1', 'required', 'string', 'max:255'],
        ];
        if ($this->input('onboarding_mode', 'trial') === 'trial') {
            $rules = array_filter($rules, fn ($key) => ! preg_match('/^(subscription|charge)(\.|$)/', $key), ARRAY_FILTER_USE_KEY);
        }
        return $rules;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['onboarding_mode' => $this->input('onboarding_mode', 'trial')]);

        if ($this->boolean('use_business_email') && is_array($this->input('user'))) {
            $this->merge(['user' => array_replace($this->input('user'), [
                'email' => $this->input('organization.email'),
            ])]);
        }

        $organization = $this->input('organization', []);
        if (is_array($organization) && blank($organization['slug'] ?? null) && filled($organization['name'] ?? null)) {
            $organization['slug'] = app(OrganizationSlugService::class)->generate((string) $organization['name']);
            $this->merge(['organization' => $organization]);
        }
    }
}
