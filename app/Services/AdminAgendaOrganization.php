<?php

namespace App\Services;

use App\Models\Organization;
use App\Tenancy\OrganizationContext;
use Illuminate\Http\Request;

class AdminAgendaOrganization
{
    public function resolve(Request $request): ?Organization
    {
        $context = app(OrganizationContext::class);
        if (! $request->user()?->is_super_admin) {
            return $context->organization;
        }
        if (! $request->filled('organization_id')) {
            return null;
        }

        $data = $request->validate(['organization_id' => ['required', 'integer', 'exists:organizations,id']]);

        return Organization::findOrFail($data['organization_id']);
    }
}
