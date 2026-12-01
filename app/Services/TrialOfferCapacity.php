<?php

namespace App\Services;

use App\Models\CommercialSolution;
use App\Models\LoyaltyCustomer;
use App\Models\Microsite;
use App\Models\Organization;
use App\Models\StaffMember;
use Illuminate\Validation\ValidationException;

class TrialOfferCapacity
{
    /** Caller holds the organization row lock. Limits come from the target snapshot,
     * not from current coverage or a mutable catalogue lookup. Approved trial
     * conversions deliberately tolerate later growth: existing resources survive,
     * while the contracted module limits continue to govern new activations.
     */
    public function assertFits(Organization $organization, array $snapshot, string $field = 'plan_id'): void
    {
        $rows = collect($snapshot['solutions'] ?? [])->keyBy('commercial_solution_id');
        $slugs = CommercialSolution::whereIn('id', $rows->keys())->pluck('slug', 'id');
        $limits = [];
        foreach ($rows as $id => $row) {
            $limits[$slugs[$id]] = (array) $row['limits'];
        }
        $usage = [
            'appointments' => ['Profesionales activos de Agenda', 'staff_count', StaffMember::withoutGlobalScopes()->where('organization_id', $organization->id)->where('is_active', true)->count()],
            'loyalty' => ['Consumidores activos de Fidelización', 'active_customers', LoyaltyCustomer::withoutGlobalScopes()->where('organization_id', $organization->id)->where('is_active', true)->count()],
            'product-sheets' => ['Fichas de producto publicadas', 'active_product_sheets', Microsite::withoutGlobalScopes()->where('organization_id', $organization->id)->where('kind', 'product')->where('is_active', true)->count()],
        ];
        $errors = [];
        foreach ($usage as $slug => [$label, $metric, $used]) {
            if ($used === 0) continue;
            if (! array_key_exists($slug, $limits)) {
                $errors[] = "$label: utilizas $used; el límite permitido es 0 porque la oferta no incluye esta solución.";
                continue;
            }
            $defined = array_key_exists($metric, $limits[$slug]);
            $capacity = $limits[$slug][$metric] ?? null;
            // Only Loyalty currently implements an explicitly unlimited capacity.
            if ($defined && $capacity === null && $slug === 'loyalty') continue;
            if (! $defined || ! is_int($capacity) || $capacity < 1) {
                $errors[] = "$label: utilizas $used; la capacidad del destino está sin definir. Solicita su revisión antes de cambiar.";
            } elseif ($used > $capacity) {
                $errors[] = "$label: utilizas $used; el límite permitido es $capacity. Retira o desactiva recursos antes de cambiar.";
            }
        }
        if ($errors) throw ValidationException::withMessages([$field => $errors]);
    }
}
