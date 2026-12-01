<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class SaveSmartLinkRequest extends FoundationRequest
{
    public function rules(): array
    {
        $link = $this->route('smartLink');

        return [
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('organization_id', $this->input('organization_id'))],
            'code' => [$link ? 'required' : 'nullable', 'string', 'max:255', Rule::unique('smart_links', 'code')->ignore($link?->id)],
            'name' => ['required', 'string', 'max:255'],
            'destination_type' => ['required', Rule::in(['redirect'])],
            'destination_url' => ['required', 'url:http,https'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
