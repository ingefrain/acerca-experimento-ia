<?php

namespace App\Http\Requests;

use App\Tenancy\OrganizationContext;
use Illuminate\Validation\Rule;

class SaveMenuRequest extends FoundationRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (! $this->user()?->is_super_admin && app(OrganizationContext::class)->id()) {
            $this->merge(['organization_id' => app(OrganizationContext::class)->id()]);
        }

        if (! $this->route('menu')) {
            $this->merge([
                'currency' => $this->input('currency', 'MXN'),
                'is_active' => $this->input('is_active', true),
                'display_mode' => $this->input('display_mode', 'visual'),
                'publication_policy' => $this->input('publication_policy', 'immediate'),
            ]);
        }
    }

    public function rules(): array
    {
        $menu = $this->route('menu');

        return [
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('organization_id', $this->input('organization_id'))],
            'slug' => $menu
                ? ['required', 'string', 'alpha_dash', 'max:255', Rule::unique('menus', 'slug')->ignore($menu->id)]
                : ['sometimes', 'nullable', 'string', 'alpha_dash', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'currency' => ['sometimes', Rule::in(['MXN'])],
            'is_active' => $menu ? ['prohibited'] : ['sometimes', 'boolean'],
            'display_mode' => ['sometimes', Rule::in($menu ? ['visual', 'images', 'pdf', 'products'] : ['visual', 'images', 'pdf'])],
            'publication_policy' => ['sometimes', Rule::in(['immediate', 'draft'])],
            'initial_images' => ['prohibited'],
        ];
    }
}
