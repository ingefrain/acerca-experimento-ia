<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Middleware, scoped lookups and domain service enforce authorization.
    }

    public function rules(): array
    {
        $scope = ['organization_id' => ['required', 'integer', 'min:1']];
        return $scope + match ($this->route()->getName()) {
            'employee.context' => [],
            'employee.access.accept' => ['revision' => ['required', 'integer', 'min:1'],
                'current_password' => ['required', 'string'], 'confirm' => ['required', 'accepted']],
            'employee.password.update' => ['current_password' => ['required', 'string'],
                'password' => \App\Security\AccountPasswordRules::rules()],
            'admin.employee-access.store' => ['user_id' => ['required', 'integer', 'min:1'], 'confirm' => ['required', 'accepted']],
            'admin.employee-access.update' => ['revision' => ['required', 'integer', 'min:1'],
                'status' => ['required', Rule::in(['pending_acceptance', 'historical', 'withdrawn', 'security_revoked'])],
                'confirm' => ['required', 'accepted']],
        };
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $allowed = array_merge(array_keys($this->rules()), ['_token', '_method']);
            if ($this->routeIs('employee.password.update')) {
                $allowed[] = 'password_confirmation';
            }
            foreach (array_diff(array_keys($this->all()), $allowed) as $field) {
                $validator->errors()->add($field, 'Este campo no se puede modificar desde este formulario.');
            }
        });
    }
}
