<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class SaveMicrositeLinkRequest extends FoundationRequest
{
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['url', 'whatsapp', 'instagram', 'facebook', 'maps', 'reviews', 'menu', 'appointment'])],
            'label' => ['required', 'string', 'max:255'],
            'url' => ['required', 'url:http,https'],
            'icon' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'between:-100000,100000'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
