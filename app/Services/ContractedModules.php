<?php

namespace App\Services;

use App\Models\User;
use App\Tenancy\OrganizationContext;

class ContractedModules
{
    public const SOLUTIONS = [
        'loyalty' => ['loyalty'],
        'smart-links' => ['smart-links', 'reviews'],
        'microsites' => ['microsite', 'product-sheets'],
        'microsite' => ['microsite'],
        'product-sheets' => ['product-sheets'],
        'menus' => ['menu'],
        'leads' => ['leads', 'product-sheets'],
        'appointments' => ['appointments'],
        'services' => ['appointments'],
        'staff' => ['appointments'],
    ];

    public function allows(User $user, string $module): bool
    {
        if (! $user->is_active || ! isset(self::SOLUTIONS[$module])) {
            return false;
        }
        if ($user->isCommercialExecutive()) {
            return false;
        }
        if ($user->is_super_admin) {
            return true;
        }
        $context = app(OrganizationContext::class);
        if ($context->user?->id !== $user->id || ! $context->organization) {
            return false;
        }
        if (! $context->organization->is_active || ! app(SubscriptionStatusService::class)->canWrite($context->organization)) {
            return false;
        }
        $solutions = app(OnboardingProgressService::class)->contractedSolutions($context->organization);

        return count(array_intersect(self::SOLUTIONS[$module], array_keys($solutions))) > 0;
    }

    /** Historical access grants consultation only, never operational coverage. */
    public function canReadHistory(User $user, string $module): bool
    {
        $context = app(OrganizationContext::class);
        if (! $user->is_active || $user->isCommercialExecutive() || ! isset(self::SOLUTIONS[$module])
            || $context->user?->id !== $user->id || ! $context->organization?->is_active) return false;
        $ids = \App\Models\CommercialSolution::whereIn('slug', self::SOLUTIONS[$module])->pluck('id')->all();
        if ($context->organization->subscriptions()->where('starts_at', '<=', now())->where('status', '!=', 'suspended')
            ->whereHas('solutions', fn ($q) => $q->whereIn('commercial_solution_id', $ids))->exists()) return true;
        foreach (\Illuminate\Support\Facades\DB::table('organization_notes')->where('organization_id', $context->id())->where('note', 'like', 'Oferta de prueba: %')->pluck('note') as $note) {
            $history = json_decode(substr($note, strlen('Oferta de prueba: ')), true);
            foreach ($history['before']['solutions'] ?? [] as $row) {
                if (in_array($row['commercial_solution_id'] ?? null, $ids, true)) return true;
            }
        }
        return false;
    }
}
