<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Validation\ValidationException;

class AgendaStaffCapacity
{
    public function summary(Organization $organization): array
    {
        $contract = $organization->currentSubscription()->first();
        $solution = $contract?->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'appointments'))->first();
        $limits = (array) ($solution?->limits ?? []);
        $value = $limits['staff_count'] ?? null;
        $capacity = $contract?->commercial_terms_confirmed_at && is_int($value) && $value > 0 ? $value : null;
        $used = $organization->staffMembers()->where('is_active', true)->count();

        return ['used' => $used, 'capacity' => $capacity, 'available' => $capacity === null ? null : max(0, $capacity - $used)];
    }

    // Caller must hold AgendaTransaction's organization lock.
    public function assertAvailable(Organization $organization): void
    {
        $summary = $this->summary($organization);
        if ($summary['capacity'] === null) {
            throw ValidationException::withMessages(['is_active' => 'Capacidad pendiente de regularización. Contacta a ACERCA antes de habilitar otro profesional.']);
        }
        if ($summary['available'] === 0) {
            throw ValidationException::withMessages(['is_active' => 'Alcanzaste la capacidad contratada de profesionales. Desactiva uno o solicita ampliar capacidad a ACERCA.']);
        }
    }
}
