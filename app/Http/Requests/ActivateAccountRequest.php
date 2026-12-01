<?php

namespace App\Http\Requests;

use App\Services\AccountActivationService;

class ActivateAccountRequest extends FoundationRequest
{
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'password.max' => 'La contraseña admite hasta 72 caracteres.',
            'password.confirmed' => 'La confirmación de contraseña no coincide.',
        ]);
    }

    public function rules(): array
    {
        return app(AccountActivationService::class)->inspect((string) $this->route('token')) ? [
            'email' => ['required', 'email', 'max:255'],
            'password' => \App\Security\AccountPasswordRules::rules(),
            'user_id' => ['prohibited'], 'organization_id' => ['prohibited'], 'role' => ['prohibited'], 'is_super_admin' => ['prohibited'], 'is_active' => ['prohibited'],
        ] : [];
    }
}
