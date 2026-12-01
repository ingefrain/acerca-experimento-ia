<?php

namespace App\Http\Requests;

use App\Http\Controllers\Admin\MemberController;
use App\Rules\UnusedUserEmail;
use Illuminate\Validation\Rule;

class StoreMemberRequest extends FoundationRequest
{
    public function rules(): array
    {
        $existing = $this->filled('user_id');
        $commercial = $this->user()->can('commercial-action', 'admin.members.store');
        abort_if($existing && ! $commercial, 403);

        return [
            'role' => ['required', Rule::in($commercial ? array_keys(MemberController::ROLES) : ['organization_editor', 'organization_viewer'])],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'name' => [$existing ? 'nullable' : 'required', 'string', 'max:255'],
            'email' => ['bail', $existing ? 'nullable' : 'required', 'email', 'max:255', new UnusedUserEmail],
            'is_active' => ['sometimes', 'boolean'], 'password' => ['prohibited'], 'password_confirmation' => ['prohibited'],
        ];
    }
}
