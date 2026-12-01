<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\StaffMember;

class AgendaSetupService
{
    public function __construct(private AppointmentAvailabilityService $availability) {}

    public function staffDiagnostics(Organization $organization, StaffMember $staff): array
    {
        if (! $staff->is_active) {
            return ['El profesional seleccionado está inactivo.'];
        }
        $services = $staff->services->where('is_active', true);
        if ($services->isEmpty()) {
            return ['Asigna al menos un servicio activo a '.$staff->name.'.'];
        }
        if ($staff->workingHours->where('is_active', true)->isEmpty()) {
            return ['Falta configurar el horario de '.$staff->name.'.'];
        }
        $branches = $organization->branches()->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return $services->filter(fn ($service) => ! $staff->workingHours->contains(fn ($hour) => $this->availability->supportsConfiguration($organization, $service, $staff, $hour, $branches)))
            ->map(fn ($service) => 'El horario actual de '.$staff->name.' no permite atender el servicio '.$service->name.' de '.$service->duration_minutes.' minutos en una sucursal compatible.')
            ->values()->all();
    }

    public function status(Organization $organization, ?array $prepared = null): array
    {
        $services = $prepared['services'] ?? $organization->services()->where('is_active', true)->orderBy('name')->get();
        $staffMembers = $prepared['staffMembers'] ?? $organization->staffMembers()->where('is_active', true)
            ->with(['services' => fn ($query) => $query->where('is_active', true),
                'workingHours' => fn ($query) => $query->where('is_active', true)->orderBy('day_of_week')->orderBy('start_time')])
            ->orderBy('name')->get();
        $branches = $prepared['branches'] ?? $organization->branches()->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $assignedStaff = $staffMembers->filter(fn ($staff) => $staff->services->isNotEmpty());
        $scheduledStaff = $assignedStaff->filter(fn ($staff) => $staff->workingHours->isNotEmpty());
        $combination = null;
        $hasCompatibleBranch = false;

        foreach ($scheduledStaff as $staff) {
            foreach ($staff->services as $service) {
                foreach ($staff->workingHours as $hour) {
                    $hasCompatibleBranch = $hasCompatibleBranch || $this->availability->supportsBranchConfiguration($service, $staff, $hour, $branches);
                    if ($this->availability->supportsConfiguration($organization, $service, $staff, $hour, $branches)) {
                        $combination = compact('service', 'staff', 'hour');
                        break 3;
                    }
                }
            }
        }

        $hasServices = $services->isNotEmpty();
        $hasStaff = $staffMembers->isNotEmpty();
        $hasAssignment = $assignedStaff->isNotEmpty();
        $hasHours = $scheduledStaff->isNotEmpty();
        $ready = $combination !== null;
        $tested = filled(data_get($organization->setup_verifications, 'appointments.verified_at'));

        return [
            'ready' => $ready,
            'tested' => $tested,
            'services' => $services,
            'staffMembers' => $staffMembers,
            'targetStaff' => $scheduledStaff->first() ?? $assignedStaff->first() ?? $staffMembers->first(),
            'combination' => $combination,
            'steps' => [
                'service' => ['label' => 'Servicio configurado', 'done' => $hasServices,
                    'message' => $hasServices ? 'Hay al menos un servicio activo.' : 'Falta crear y activar un servicio.'],
                'staff' => ['label' => 'Profesional configurado', 'done' => $hasStaff,
                    'message' => $hasStaff ? 'Hay al menos un profesional activo.' : 'Falta crear y activar un profesional.'],
                'assignment' => ['label' => 'Servicio asignado', 'done' => $hasAssignment,
                    'message' => $hasAssignment ? 'Hay un servicio activo asignado a un profesional activo.' : 'El profesional no tiene servicios activos asignados.'],
                'hours' => ['label' => 'Horarios configurados', 'done' => $hasHours,
                    'message' => $hasHours ? 'Hay horarios semanales activos para una asignación.' : ($hasAssignment ? 'Falta configurar horarios para '.$assignedStaff->first()->name.'.' : 'Asigna primero un servicio a un profesional.')],
                'verification' => ['label' => 'Agenda lista', 'done' => $ready,
                    'message' => $ready ? 'Agenda lista para recibir reservas.' : $this->readinessMessage($hasHours, $hasCompatibleBranch, $assignedStaff)],
                'test' => ['label' => 'Prueba pública', 'done' => $tested,
                    'message' => $tested ? 'La prueba pública fue registrada.' : ($ready ? 'Abre la agenda pública y comprueba un horario.' : 'Completa la configuración antes de probar la agenda pública.')],
            ],
        ];
    }

    private function readinessMessage(bool $hasHours, bool $hasCompatibleBranch, $assignedStaff): string
    {
        if (! $hasHours) {
            return $assignedStaff->isNotEmpty()
                ? 'Falta configurar horarios para '.$assignedStaff->first()->name.'.'
                : 'Falta una asignación con horarios activos.';
        }

        if (! $hasCompatibleBranch) {
            return 'El servicio, el profesional y sus horarios no coinciden en una sucursal compatible.';
        }

        return 'Los horarios existentes no permiten atender la duración del servicio.';
    }
}
