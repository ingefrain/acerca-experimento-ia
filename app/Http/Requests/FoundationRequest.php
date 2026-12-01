<?php

namespace App\Http\Requests;

use App\Support\ContactInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;

abstract class FoundationRequest extends FormRequest
{
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            foreach (['is_super_admin', 'internal_role', 'created_by', 'user.is_super_admin', 'user.internal_role'] as $field) {
                if ($this->exists($field)) {
                    $validator->errors()->add($field, 'Este campo no se puede asignar desde el formulario.');
                }
            }
            if ($this->user()?->isCommercialExecutive()) {
                foreach (['acquired_by', 'acquisition_type', 'organization.acquired_by', 'organization.acquisition_type'] as $field) {
                    if ($this->exists($field)) $validator->errors()->add($field, 'La captación se asigna en el servidor.');
                }
            }
        });
    }

    public function messages(): array
    {
        return Arr::dot(Arr::except(Lang::get('validation', [], 'es'), 'attributes'));
    }

    public function attributes(): array
    {
        return Lang::get('validation.attributes', [], 'es');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(ContactInput::normalize($this->input()));
    }

    public function authorize(): bool
    {
        // Route middleware and policies remain the authorization boundary.
        return true;
    }
}
