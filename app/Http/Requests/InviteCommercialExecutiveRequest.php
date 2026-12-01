<?php

namespace App\Http\Requests;

use App\Rules\UnusedUserEmail;

class InviteCommercialExecutiveRequest extends FoundationRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('internal');
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:255'], 'email' => ['bail', 'required', 'email', 'max:255', new UnusedUserEmail],
            'role' => ['prohibited'], 'password' => ['prohibited'], 'password_confirmation' => ['prohibited'], 'organization_id' => ['prohibited']];
    }
}
