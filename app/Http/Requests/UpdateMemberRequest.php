<?php

namespace App\Http\Requests;

use App\Http\Controllers\Admin\MemberController;
use Illuminate\Validation\Rule;

class UpdateMemberRequest extends FoundationRequest
{
    public function rules(): array
    {
        return ['role' => ['required', Rule::in($this->user()->is_super_admin ? array_keys(MemberController::ROLES) : ['organization_editor', 'organization_viewer'])], 'is_active' => ['required', 'boolean']];
    }
}
