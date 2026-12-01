<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ScheduleBlockRequest;
use App\Http\Requests\WeeklyScheduleRequest;
use App\Http\Requests\WorkingHourRequest;
use App\Models\StaffMember;
use App\Services\AgendaConfigurationService;
use App\Services\AgendaSetupNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StaffScheduleController extends Controller
{
    public function saveWeek(WeeklyScheduleRequest $request, StaffMember $staff, AgendaConfigurationService $agenda, AgendaSetupNavigation $navigation): RedirectResponse
    {
        $context = $navigation->context($request, $staff->organization);
        $agenda->saveWeek($staff, $request->validated());

        return $navigation->redirect($context ?? ['organization_id' => $staff->organization_id,
            'staff_member_id' => $staff->id, 'branch_id' => $request->validated('branch_id'), 'section' => 'hours'], 'Horario semanal actualizado.');
    }

    public function storeHour(WorkingHourRequest $request, StaffMember $staff, AgendaConfigurationService $agenda): RedirectResponse
    {
        $agenda->saveHour($staff, $request->validated());

        return back()->with('status', 'Horario agregado.');
    }

    public function updateHour(WorkingHourRequest $request, StaffMember $staff, int $hour, AgendaConfigurationService $agenda): RedirectResponse
    {
        $agenda->saveHour($staff, $request->validated(), $staff->workingHours()->findOrFail($hour));

        return back()->with('status', 'Horario actualizado.');
    }

    public function deleteHour(StaffMember $staff, int $hour, AgendaConfigurationService $agenda): RedirectResponse
    {
        $agenda->deleteHour($staff, $staff->workingHours()->findOrFail($hour));

        return back()->with('status', 'Horario eliminado.');
    }

    public function storeBlock(ScheduleBlockRequest $request, StaffMember $staff, AgendaConfigurationService $agenda): RedirectResponse
    {
        $navigation = app(AgendaSetupNavigation::class);
        $context = $navigation->context($request, $staff->organization);
        $agenda->createBlock($staff, $request->validated());
        if ($context) {
            return $navigation->redirect($context, 'Ausencia agregada.');
        }

        return back()->with('status', 'Bloqueo agregado.');
    }

    public function deleteBlock(Request $request, StaffMember $staff, int $block, AgendaConfigurationService $agenda): RedirectResponse
    {
        $navigation = app(AgendaSetupNavigation::class);
        $context = $navigation->context($request, $staff->organization);
        $agenda->deleteBlock($staff, $staff->scheduleBlocks()->findOrFail($block));
        if ($context) {
            return $navigation->redirect($context, 'Ausencia eliminada.');
        }

        return back()->with('status', 'Bloqueo eliminado.');
    }
}
