<?php

namespace App\Http\Requests;

class SaveMenuCategoryRequest extends FoundationRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['required', 'integer', 'between:-100000,100000'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
