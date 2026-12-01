<?php

namespace App\Http\Requests;

use App\Models\StaffMember;
use App\Rules\MexicanPhone;
use Illuminate\Validation\Rule;

class SaveAgendaResourceRequest extends FoundationRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $service = $this->routeIs('admin.services.*');

        return [
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('organization_id', $this->input('organization_id'))],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
            'confirm_cancellations' => ['sometimes', 'boolean'],
            'expected_future_count' => ['sometimes', 'integer', 'min:0'],
            'assigned_ids' => ['sometimes', 'array'],
            'assigned_ids.*' => ['integer', 'distinct', Rule::exists($service ? 'staff_members' : 'services', 'id')->where('organization_id', $this->input('organization_id'))],
        ] + ($service ? [
            'description' => ['nullable', 'string', 'max:5000'],
            'duration_minutes' => ['required', 'integer', 'between:1,1440'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
        ] : [
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', new MexicanPhone(StaffMember::find($this->route('staff'))?->phone)],
            'bio' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    public function attributes(): array
    {
        return ['duration_minutes' => 'duración en minutos', 'assigned_ids.*' => 'asignación', 'organization_id' => 'organización', 'branch_id' => 'sucursal'];
    }
}
