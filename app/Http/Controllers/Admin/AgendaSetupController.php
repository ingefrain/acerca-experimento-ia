<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\AdminAgendaOrganization;
use App\Services\AgendaSetupService;
use App\Services\AgendaTransaction;
use App\Services\AppointmentAvailabilityService;
use App\Services\NotificationDispatcher;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AgendaSetupController extends Controller
{
    public function confirmation(Request $request, AdminAgendaOrganization $selection)
    {
        $organization = $selection->resolve($request);
        abort_unless($organization, 422);
        $request->validate(['requires_customer_confirmation' => ['required', 'boolean']]);
        $required = $request->boolean('requires_customer_confirmation');
        if ($required && ! app(NotificationDispatcher::class)->canDeliverEmail()) {
            throw ValidationException::withMessages(['requires_customer_confirmation' => 'Activa el correo transaccional y su cola antes de requerir confirmación.']);
        }
        app(AgendaTransaction::class)->run($organization->id, function (Organization $locked) use ($required) {
            $locked->requires_customer_confirmation = $required;
            $locked->save();
        });

        return redirect()->route('admin.appointments.setup', ['organization_id' => $organization->id])->with('success', 'Confirmaciones actualizadas.');
    }

    public function __invoke(Request $request, AdminAgendaOrganization $selection, AgendaSetupService $setup)
    {
        $organization = $selection->resolve($request);
        $staffMembers = $organization?->staffMembers()->with(['services', 'branch'])->orderBy('name')->get() ?? collect();
        $services = $organization?->services()->with('staffMembers')->orderBy('name')->get() ?? collect();
        $branches = $organization?->branches()->orderBy('name')->get() ?? collect();
        $request->validate(['staff_member_id' => ['nullable', 'integer'], 'branch_id' => ['nullable', 'integer'],
            'preview_service_id' => ['nullable', 'integer'], 'preview_date' => ['nullable', 'date_format:Y-m-d'],
            'section' => ['nullable', 'in:services,professionals,hours,options,availability'], 'switch_staff' => ['nullable', 'boolean']]);
        $staff = $request->filled('staff_member_id') ? $staffMembers->firstWhere('id', (int) $request->staff_member_id) : $staffMembers->first();
        abort_if($request->filled('staff_member_id') && ! $staff, 404);
        $branchId = $request->filled('branch_id') ? (int) $request->branch_id : $staff?->branch_id;
        abort_if($branchId && ! $branches->contains('id', $branchId), 404);
        if ($request->boolean('switch_staff') && $staff?->branch_id) {
            $branchId = $staff->branch_id;
        }
        abort_if($staff?->branch_id && $branchId !== $staff->branch_id, 422);
        $staff?->load(['workingHours' => fn ($q) => $q->with('branch')->orderBy('start_time'),
            'scheduleBlocks' => fn ($q) => $q->where('ends_at', '>', now())->orderBy('starts_at')]);
        $previewSlots = null;
        $previewError = null;
        if ($organization && $staff && $request->filled('preview_date')) {
            abort_unless($services->contains('id', (int) $request->preview_service_id), 404);
            try {
                $previewSlots = app(AppointmentAvailabilityService::class)->slots($organization->id, (int) $request->preview_service_id, $staff->id, $branchId, $request->preview_date);
            } catch (ValidationException $exception) {
                $previewError = collect($exception->errors())->flatten()->first();
            }
        }

        return view('admin.agenda.setup', [
            'staffDiagnostics' => $organization && $staff ? $setup->staffDiagnostics($organization, $staff) : [],
            ...compact('staffMembers', 'services', 'branches', 'staff', 'branchId', 'previewSlots', 'previewError'),
            'organization' => $organization,
            'organizations' => $request->user()->is_super_admin ? Organization::orderBy('name')->get() : collect([$organization]),
            'agenda' => $organization ? $setup->status($organization) : null,
        ]);
    }
}
