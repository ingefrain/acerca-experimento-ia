<?php

namespace App\Http\Requests;

use App\Models\User;

class LoginRequest extends FoundationRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        if ($this->input('mode') !== 'unified') return;
        $value = is_string($this->input('identifier')) ? trim($this->input('identifier')) : '';
        $username = \App\Identity\IdentitySupport::enabled() && ! str_contains($value, '@');
        $this->attributes->set('unified_invalid', $username && ! preg_match('/^[a-z][a-z0-9._-]{2,31}$/iD', $value));
        $this->merge(['mode' => $username ? 'username' : 'legacy', $username ? 'username' : 'email' => $value]);
    }

    public function credentials(): array
    {
        $data = $this->safe()->only(['email', 'password']);
        // Existing mixed-case accounts remain usable; do not rewrite persisted emails.
        $data['email'] = User::whereRaw('LOWER(email) = ?', [$data['email']])->value('email') ?? $data['email'];

        return $data;
    }

    public function rules(): array
    {
        return [
            'mode' => ['sometimes', 'in:legacy,username,personal_email,employee_number'],
            'email' => [in_array($this->input('mode', 'legacy'), ['legacy','personal_email'], true) ? 'required' : 'nullable', 'email', 'max:255'],
            'username' => ['required_if:mode,username', 'nullable', 'string', 'max:32'],
            'company_code' => ['required_if:mode,employee_number', 'nullable', 'string', 'max:12'],
            'employee_number' => ['required_if:mode,employee_number', 'nullable', 'string', 'max:32'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }
}
