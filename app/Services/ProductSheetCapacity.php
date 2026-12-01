<?php
namespace App\Services;
use App\Models\{Microsite, Organization};
use Illuminate\Validation\ValidationException;
class ProductSheetCapacity
{
    public function summary(Organization $organization): array
    {
        $contract = $organization->currentSubscription()->first();
        $row = $contract?->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'product-sheets'))->first();
        $limits = (array) ($row?->limits ?? []);
        $capacity = $contract?->commercial_terms_confirmed_at && in_array($limits['active_product_sheets'] ?? null, [100,500,2000], true)
            ? $limits['active_product_sheets'] : null;
        $used = Microsite::withoutGlobalScopes()->where('organization_id', $organization->id)->where('kind', 'product')->where('is_active', true)->count();
        return ['capacity' => $capacity, 'used' => $used, 'available' => $capacity === null ? null : max(0, $capacity-$used)];
    }

    // Caller holds the organization row lock, before locking or saving any page.
    public function validateWrite(Organization $organization, Microsite $page, array $data): void
    {
        $kind = $data['kind'] ?? $page->kind ?? 'standard';
        $active = (bool) ($data['is_active'] ?? $page->is_active);
        $access = app(SubscriptionStatusService::class);
        if ($kind !== 'product') {
            abort_unless($access->canUseSolution($organization, 'microsite'), 403);
            return;
        }
        $increase = $active && (! $page->exists || $page->kind !== 'product' || ! $page->is_active);
        if (! $increase && $page->exists && $page->kind === 'product') return;
        if (! $access->canUseSolution($organization, 'product-sheets')) {
            throw ValidationException::withMessages(['is_active' => 'Necesitas Fichas de producto vigentes y una capacidad definida. Los registros existentes se conservan.']);
        }
        $summary = $this->summary($organization);
        if ($increase && $summary['used'] >= $summary['capacity']) {
            throw ValidationException::withMessages(['is_active' => "Alcanzaste {$summary['capacity']} fichas publicadas. Retira una ficha o solicita un nivel superior a ACERCA."]);
        }
    }
}
