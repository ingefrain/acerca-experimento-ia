<?php

namespace App\Services;

use App\Models\LoyaltyCustomer;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionSolution;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoyaltyCommercial
{
    public const TIERS = [
        'essential' => ['name' => 'Esencial', 'capacity' => 500, 'cents' => 9900],
        'business' => ['name' => 'Negocio', 'capacity' => 1000, 'cents' => 14900],
        'unlimited' => ['name' => 'Ilimitado', 'capacity' => null, 'cents' => 24900],
    ];

    public function levels(): array
    {
        // Legacy values remain only as compatibility for contracts predating initialization.
        $levels = self::TIERS;
        foreach (\App\Models\CommercialServiceLevel::whereHas('commercialSolution', fn ($q) => $q->where('slug', 'loyalty'))->get() as $row) {
            $levels[$row->key] = ['name' => $row->name, 'capacity' => $row->capacity, 'cents' => Money::cents($row->monthly_price), 'active' => $row->is_active];
        }
        return $levels;
    }

    public function solution(Subscription $subscription): ?SubscriptionSolution
    {
        return $subscription->solutions()->whereHas('commercialSolution', fn ($query) => $query->where('slug', 'loyalty'))->first();
    }

    public function includedTier(SubscriptionSolution|\App\Models\PlanSolution|null $solution): ?string
    {
        $limits = (array) ($solution?->limits ?? []);
        if (! array_key_exists('active_customers', $limits)) {
            return null;
        }

        return match ($limits['active_customers']) {
            500 => 'essential', 1000 => 'business', null => 'unlimited', default => null
        };
    }

    public function surchargeCents(Subscription $subscription, ?string $tier = null): int
    {
        $solution = $this->solution($subscription);
        $included = $this->includedTier($solution);
        if (! $included) {
            return 0; // Undefined legacy conditions never imply unlimited or a new charge.
        }
        $current = $solution->loyalty_tier ?? $included;
        if ($tier === null || $tier === $current) {
            return $solution->loyalty_supplement !== null ? Money::cents($solution->loyalty_supplement)
                : max(0, self::TIERS[$current]['cents'] - self::TIERS[$included]['cents']);
        }
        if (array_search($tier, array_keys(self::TIERS), true) <= array_search($included, array_keys(self::TIERS), true)) {
            return 0; // The original package already covers this level, even after catalogue edits.
        }
        $baseline = $solution->loyalty_included_price !== null ? Money::cents($solution->loyalty_included_price) : self::TIERS[$included]['cents'];
        return max(0, $this->levels()[$tier]['cents'] - $baseline);
    }

    public function monthlyCents(Subscription $subscription, ?string $tier = null): int
    {
        return Money::cents($subscription->amount) + $this->surchargeCents($subscription, $tier);
    }

    public function profile(Organization $organization): array
    {
        $subscription = $organization->currentSubscription()->first();
        $solution = $subscription ? $this->solution($subscription) : null;
        $included = $this->includedTier($solution);
        $tier = $included ? ($solution->loyalty_tier ?? $included) : null;
        $capacity = $tier ? self::TIERS[$tier]['capacity'] : null;
        $active = LoyaltyCustomer::where('organization_id', $organization->id)->where('is_active', true)->count();

        return ['subscription' => $subscription, 'solution' => $solution, 'included' => $included, 'tier' => $tier,
            'capacity' => $capacity, 'active' => $active, 'available' => $capacity === null ? null : max(0, $capacity - $active),
            'percent' => $capacity === null ? null : (int) floor($active * 100 / $capacity),
            'monthly_cents' => $subscription ? $this->monthlyCents($subscription) : null];
    }

    public function assertSpace(Organization $organization): void
    {
        $profile = $this->profile($organization);
        if (! $profile['tier']) {
            throw ValidationException::withMessages(['capacity' => 'La capacidad incluida todavía no está definida. Solicita a ACERCA su asignación explícita.']);
        }
        if ($profile['capacity'] !== null && $profile['active'] >= $profile['capacity']) {
            throw ValidationException::withMessages(['capacity' => 'Alcanzaste la capacidad contratada. Mejora tu nivel o desactiva consumidores para liberar lugares.']);
        }
    }

    public function register(Organization $organization, string $name, string $phone): LoyaltyCustomer
    {
        $phone = LoyaltyCustomer::normalizePhone($phone);

        return DB::transaction(function () use ($organization, $name, $phone) {
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $existing = LoyaltyCustomer::where('organization_id', $organization->id)->where('phone_normalized', $phone)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertSpace($organization);

            return LoyaltyCustomer::create(['organization_id' => $organization->id, 'name' => trim($name), 'phone_normalized' => $phone]);
        }, 3);
    }

    public function setActive(Organization $organization, array $ids, bool $active): void
    {
        DB::transaction(function () use ($organization, $ids, $active) {
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $ids = array_values(array_unique($ids));
            $customers = LoyaltyCustomer::where('organization_id', $organization->id)->whereIn('id', $ids)->lockForUpdate()->get();
            abort_unless($customers->count() === count($ids), 404);
            foreach ($customers as $customer) {
                if ($customer->is_active === $active) {
                    continue;
                }
                if ($active) {
                    $this->assertSpace($organization);
                }
                $customer->update(['is_active' => $active]);
            }
        }, 3);
    }

    public function initialize(Organization $organization, string $tier, int $actor): void
    {
        DB::transaction(function () use ($organization, $tier, $actor) {
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $subscription = $organization->currentSubscription()->lockForUpdate()->firstOrFail();
            $solution = $this->solution($subscription);
            if (! $solution || ! $subscription->commercial_terms_confirmed_at || $this->includedTier($solution)) {
                throw ValidationException::withMessages(['tier' => 'La capacidad incluida ya está definida o Fidelización no está contratada.']);
            }
            $this->validateCapacity($organization, $tier);
            $limits = (array) $solution->limits;
            if (array_key_exists('active_customers', $limits)) {
                throw ValidationException::withMessages(['tier' => 'La capacidad contractual existente requiere revisión; no se sobrescribió.']);
            }
            $limits['active_customers'] = self::TIERS[$tier]['capacity'];
            $solution->update(['limits' => $limits, 'loyalty_tier' => $tier, 'loyalty_initialized_at' => now(), 'loyalty_initialized_by' => $actor,
                'loyalty_included_price' => number_format($this->levels()[$tier]['cents'] / 100, 2, '.', ''), 'loyalty_supplement' => 0]);
        }, 3);
    }

    public function changeTier(Organization $organization, string $tier): void
    {
        PermanentDemo::assertBillable($organization->id);
        DB::transaction(function () use ($organization, $tier) {
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $subscription = $organization->currentSubscription()->lockForUpdate()->firstOrFail();
            $solution = $this->solution($subscription);
            $included = $this->includedTier($solution);
            if ($subscription->is_free_trial) {
                throw ValidationException::withMessages(['tier' => 'Tu prueba conserva acceso completo. Selecciona tu contratación posterior desde Mi plan.']);
            }
            if (! $organization->is_active || ! $subscription->commercial_terms_confirmed_at || ! $included
                || $subscription->billing_mode !== 'manual' || $subscription->billing_interval !== 'monthly' || $subscription->currency !== 'MXN'
                || ! app(SubscriptionStatusService::class)->canWrite($organization->fresh())) {
                throw ValidationException::withMessages(['tier' => 'El contrato no permite cambiar la capacidad de Fidelización en este momento.']);
            }
            $this->validateCapacity($organization, $tier);
            if (($solution->loyalty_tier ?? $included) === $tier) {
                return; // Repeated submission is an unchanged replay.
            }
            $period = $this->currentPeriodStart($subscription);
            if ($solution->loyalty_changed_period_start?->eq($period)) {
                throw ValidationException::withMessages(['tier' => 'Ya realizaste un cambio de nivel en este periodo. Espera al siguiente periodo de facturación.']);
            }
            \App\Models\CommercialServiceLevel::whereHas('commercialSolution', fn ($q) => $q->where('slug', 'loyalty'))->lockForUpdate()->get();
            $solution->update(['loyalty_tier' => $tier, 'loyalty_changed_period_start' => $period,
                'loyalty_included_price' => $solution->loyalty_included_price ?? number_format(self::TIERS[$included]['cents'] / 100, 2, '.', ''),
                'loyalty_supplement' => number_format($this->surchargeCents($subscription, $tier) / 100, 2, '.', '')]);
        }, 3);
    }

    private function validateCapacity(Organization $organization, string $tier): void
    {
        if (! isset(self::TIERS[$tier])) {
            throw ValidationException::withMessages(['tier' => 'Selecciona un nivel válido.']);
        }
        if (($this->levels()[$tier]['active'] ?? true) === false) {
            throw ValidationException::withMessages(['tier' => 'Este nivel no está disponible para nuevas contrataciones.']);
        }
        $capacity = self::TIERS[$tier]['capacity'];
        if ($capacity !== null && LoyaltyCustomer::where('organization_id', $organization->id)->where('is_active', true)->count() > $capacity) {
            throw ValidationException::withMessages(['tier' => 'Desactiva suficientes consumidores antes de elegir este nivel.']);
        }
    }

    public function currentPeriodStart(Subscription $subscription): CarbonImmutable
    {
        // A prepaid future charge must not unlock another change in today's period.
        $charge = $subscription->charges()->where('kind', 'subscription')->where('status', 'paid')
            ->where('period_start', '<=', now())->orderByDesc('period_start')->first();
        if ($charge?->period_start) {
            return $charge->period_start;
        }
        if ($subscription->trial_ends_at) {
            return $subscription->starts_at;
        }
        $future = $subscription->charges()->where('kind', 'subscription')->where('status', 'paid')
            ->where('period_start', '>', now())->orderBy('period_start')->first();
        $end = $future?->period_start ?? $subscription->renews_at;
        if (! $end) {
            throw ValidationException::withMessages(['tier' => 'Define el periodo de facturación antes de cambiar de nivel.']);
        }
        $start = $end->subMonthNoOverflow();

        return $start->lt($subscription->starts_at) ? $subscription->starts_at : $start;
    }
}
