<?php

namespace App\Http\Requests;

class SaveMenuItemRequest extends FoundationRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['nullable', 'numeric', 'between:0,99999999.99', 'decimal:0,2'],
            'sort_order' => ['required', 'integer', 'between:-100000,100000'],
            'is_active' => ['required', 'boolean'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_image' => ['sometimes', 'boolean'],
        ];
    }
}
