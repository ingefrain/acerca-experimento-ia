<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class SaveMicrositeRequest extends FoundationRequest
{
    public function rules(): array
    {
        $microsite = $this->route('microsite');

        return [
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('organization_id', $this->input('organization_id'))],
            'slug' => ['required', 'string', 'alpha_dash', 'max:255', Rule::unique('microsites', 'slug')->ignore($microsite?->id)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'kind' => ['sometimes', Rule::in(['standard', 'product'])],
            'creator_name' => ['nullable', 'string', 'max:160'],
            'materials' => ['nullable', 'string', 'max:255'],
            'dimensions' => ['nullable', 'string', 'max:160'],
            'additional_information' => ['nullable', 'string', 'max:5000'],
            'photos' => ['sometimes', 'array', 'max:1'],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_photos' => ['sometimes', 'array', 'max:6'],
            'remove_photos.*' => ['integer', 'min:0', 'max:5'],
            'primary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'secondary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_active' => ['required', 'boolean'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'cover' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_logo' => ['sometimes', 'boolean'],
            'remove_cover' => ['sometimes', 'boolean'],
        ];
    }
}
