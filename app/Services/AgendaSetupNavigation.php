<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AgendaSetupNavigation
{
    public function context(Request $request, Organization $organization): ?array
    {
        if (! $request->boolean('agenda_setup')) {
            return null;
        }
        abort_unless(is_scalar($request->input('organization_id')) && (string) $request->input('organization_id') === (string) $organization->id, 403, 'Organización no autorizada.');
        $data = $request->validate([
            'selected_staff_id' => ['nullable', 'integer', Rule::exists('staff_members', 'id')->where('organization_id', $organization->id)],
            'setup_branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('organization_id', $organization->id)],
            'setup_section' => ['required', Rule::in(['services', 'professionals', 'hours', 'options', 'availability'])],
        ]);

        return ['organization_id' => $organization->id, 'staff_member_id' => $data['selected_staff_id'] ?? null,
            'branch_id' => $data['setup_branch_id'] ?? null, 'section' => $data['setup_section']];
    }

    public function redirect(array $context, string $message)
    {
        return redirect()->to(route('admin.appointments.setup', $context).'#'.$context['section'])->with('status', $message);
    }
}
