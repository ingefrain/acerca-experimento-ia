<?php

namespace App\Services;

use App\Models\CommercialSolution;
use App\Models\Plan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CommercialCatalogInitializer
{
    public const OFFERS = [
        'fichas-esencial' => ['solution' => 'product-sheets', 'key' => 'essential', 'name' => 'Esencial', 'plan' => 'Fichas Esencial', 'metric' => 'active_product_sheets', 'capacity' => 100, 'price' => 99],
        'fichas-negocio' => ['solution' => 'product-sheets', 'key' => 'business', 'name' => 'Negocio', 'plan' => 'Fichas Negocio', 'metric' => 'active_product_sheets', 'capacity' => 500, 'price' => 199],
        'fichas-superior' => ['solution' => 'product-sheets', 'key' => 'superior', 'name' => 'Superior', 'plan' => 'Fichas Superior', 'metric' => 'active_product_sheets', 'capacity' => 2000, 'price' => 349],
        'menu-esencial' => ['solution' => 'menu', 'key' => 'essential', 'name' => 'Esencial', 'plan' => 'Menú Esencial', 'metric' => 'menu_views_monthly', 'capacity' => 1000, 'price' => 129],
        'menu-negocio' => ['solution' => 'menu', 'key' => 'business', 'name' => 'Negocio', 'plan' => 'Menú Negocio', 'metric' => 'menu_views_monthly', 'capacity' => 5000, 'price' => 229],
        'menu-ilimitado' => ['solution' => 'menu', 'key' => 'unlimited', 'name' => 'Ilimitado', 'plan' => 'Menú Ilimitado', 'metric' => 'menu_views_monthly', 'capacity' => null, 'price' => 349],
        'agenda' => ['solution' => 'appointments', 'key' => 'essential', 'name' => 'Esencial', 'plan' => 'Agenda Esencial', 'metric' => 'staff_count', 'capacity' => 1, 'price' => 249],
        'agenda-negocio' => ['solution' => 'appointments', 'key' => 'business', 'name' => 'Negocio', 'plan' => 'Agenda Negocio', 'metric' => 'staff_count', 'capacity' => 3, 'price' => 349],
        'agenda-superior' => ['solution' => 'appointments', 'key' => 'superior', 'name' => 'Superior', 'plan' => 'Agenda Superior', 'metric' => 'staff_count', 'capacity' => 10, 'price' => 599],
    ];

    public const PREVIOUS_AGENDA_OFFERS = ['agenda' => [3, 349], 'agenda-negocio' => [5, 449]];

    public const BASIC_SOLUTIONS = [
        'appointments' => ['staff_count' => 1], 'loyalty' => ['active_customers' => 500],
        'smart-links' => [], 'microsite' => [], 'reviews' => [], 'leads' => [],
    ];

    public const PRO_SOLUTIONS = ['appointments' => ['staff_count' => 10], 'loyalty' => ['active_customers' => null], 'microsite' => [], 'smart-links' => [], 'reviews' => [], 'leads' => []];

    /** Catalogue only: never writes subscriptions, charges or payment operations. */
    public function initializeOffers(bool $packages = false, bool $confirmed = false): array
    {
        return DB::transaction(function () use ($packages, $confirmed) {
            (new \Database\Seeders\LoyaltyCommercialCatalogSeeder)->run(confirmed: $confirmed);
            $plans = [];
            foreach (LoyaltyCommercial::TIERS as $key => $fields) {
                $level = \App\Models\CommercialServiceLevel::whereHas('commercialSolution', fn ($q) => $q->where('slug', 'loyalty'))->where('key', $key)->firstOrFail();
                $slug = 'fidelizacion-'.match ($key) { 'essential' => 'esencial', 'business' => 'negocio', 'unlimited' => 'ilimitado' };
                if (Money::cents($level->monthly_price) !== $fields['cents'] || Money::cents(Plan::where('slug', $slug)->firstOrFail()->price) !== $fields['cents']) {
                    throw new RuntimeException("Precio diferente al catálogo aprobado en $slug; revisa antes de modificarlo.");
                }
            }
            foreach (self::OFFERS as $slug => $offer) {
                $solution = CommercialSolution::firstOrCreate(['slug' => $offer['solution']], CommercialCapabilities::CATALOG[$offer['solution']]);
                // Reload database defaults before deriving availability for the first offer.
                $solution = CommercialSolution::whereKey($solution->id)->lockForUpdate()->firstOrFail();
                $level = $solution->levels()->firstOrCreate(['key' => $offer['key']], [
                    'name' => $offer['name'], 'metric' => $offer['metric'], 'capacity' => $offer['capacity'],
                    'monthly_price' => $offer['price'], 'is_active' => true,
                ]);
                $previous = self::PREVIOUS_AGENDA_OFFERS[$slug] ?? null;
                if ($confirmed && $previous && $level->metric === 'staff_count'
                    && $level->capacity === $previous[0] && Money::cents($level->monthly_price) === $previous[1] * 100) {
                    $level->update(['capacity' => $offer['capacity'], 'monthly_price' => $offer['price']]);
                }
                if ($level->metric !== $offer['metric'] || $level->capacity !== $offer['capacity']) {
                    throw new RuntimeException("Capacidad incompatible en $slug; catálogo conservado.");
                }
                if (Money::cents($level->monthly_price) !== $offer['price'] * 100) {
                    throw new RuntimeException("Precio diferente al catálogo aprobado en $slug; no se sobrescribió.");
                }
                $limits = [$offer['metric'] => $offer['capacity']];
                if ($offer['solution'] === 'menu') { $limits = ['branch_count' => 1] + $limits; }
                $equivalents = Plan::where('currency', 'MXN')->where('billing_interval', 'monthly')
                    ->whereNotIn('slug', ['basico', 'pro', 'conversion', 'presencia', 'demo-loyalty-package'])
                    ->whereHas('solutions', fn ($q) => $q->where('commercial_solution_id', $solution->id))->with('solutions')->lockForUpdate()->get()
                    ->filter(fn ($p) => $p->solutions->count() === 1 && ((array) $p->solutions->first()->limits == $limits
                        || ($confirmed && $previous && $slug === 'agenda' && $p->slug === 'agenda-esencial'
                            && Money::cents($p->price) === $previous[1] * 100
                            && (array) $p->solutions->first()->limits === ['staff_count' => $previous[0]])));
                if ($equivalents->count() > 1) {
                    throw new RuntimeException("Hay ofertas individuales equivalentes duplicadas para $slug; requiere revisión.");
                }
                $plan = Plan::where('slug', $slug)->lockForUpdate()->first() ?? $equivalents->first();
                if (Plan::whereRaw('LOWER(name) = ?', [mb_strtolower($offer['plan'])])->when($plan, fn ($q) => $q->where('id', '!=', $plan->id))->exists()) {
                    throw new RuntimeException("Otra oferta ocupa el nombre o clave de $slug; revisa antes de inicializar.");
                }
                $plan ??= Plan::create(['slug' => $slug, 'name' => $offer['plan'], 'price' => $level->monthly_price,
                    'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => $solution->is_active && $level->is_active]);
                Plan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
                if ($confirmed && $previous && $plan->currency === 'MXN' && $plan->billing_interval === 'monthly'
                    && Money::cents($plan->price) === $previous[1] * 100) {
                    $legacyRows = $plan->solutions()->get();
                    if ($legacyRows->count() === 1 && $legacyRows->first()->commercial_solution_id === $solution->id
                        && (array) $legacyRows->first()->limits === ['staff_count' => $previous[0]]) {
                        $plan->update(['price' => $offer['price']]);
                        $legacyRows->first()->update(['limits' => $limits]);
                    }
                }
                if ($plan->currency !== 'MXN' || $plan->billing_interval !== 'monthly' || Money::cents($plan->price) !== $offer['price'] * 100) {
                    throw new RuntimeException("Condiciones incompatibles en $slug; no se sobrescribieron.");
                }
                $plans[$slug] = $plan;
                if ($plan->wasRecentlyCreated) {
                    $plan->solutions()->create(['commercial_solution_id' => $solution->id, 'limits' => $limits]);
                } else {
                    $rows = $plan->solutions()->get();
                    if ($rows->count() !== 1 || $rows->first()->commercial_solution_id !== $solution->id
                        || (array) $rows->first()->limits != $limits) {
                        throw new RuntimeException("Inclusiones incompatibles en $slug; no se modificaron.");
                    }
                }
            }
            if ($packages) {
                if (! $confirmed) throw new RuntimeException('Confirma el catálogo de lanzamiento.');
                foreach (['basico' => ['Básico', 399, self::BASIC_SOLUTIONS], 'pro' => ['Pro', 799, self::PRO_SOLUTIONS]] as $slug => [$name, $price, $definitions]) {
                    $package = Plan::firstOrCreate(['slug' => $slug], ['name' => $name, 'price' => $price, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
                    $package = Plan::whereKey($package->id)->lockForUpdate()->firstOrFail();
                    if ($package->currency !== 'MXN' || $package->billing_interval !== 'monthly' || Money::cents($package->price) !== $price * 100) throw new RuntimeException('Precio inesperado en '.$slug);
                    $current = [];
                    foreach ($package->solutions()->with('commercialSolution')->get() as $row) $current[$row->commercialSolution->slug] = (array) $row->limits;
                    $expected = $definitions; ksort($expected); ksort($current);
                    if ($current !== $expected) {
                        $input = [];
                        foreach ($definitions as $solutionSlug => $limits) {
                            $solution = CommercialSolution::firstOrCreate(['slug' => $solutionSlug], CommercialCapabilities::CATALOG[$solutionSlug]);
                            $metrics = [];
                            foreach ($limits as $metric => $value) $metrics[$metric] = ['mode' => $value === null ? 'unlimited' : 'value', 'value' => $value === null ? null : (string) $value];
                            $input[$solution->id] = ['included' => true, 'metrics' => $metrics];
                        }
                        app(CommercialTerms::class)->savePlan($package, ['solutions' => $input]);
                    }
                }
                Plan::whereIn('slug', ['presencia', 'conversion'])->where('is_active', true)->update(['is_active' => false]);
            }
            return $plans;
        });
    }

    /** Only the approved trial launch catalogue; never rewrites other offers or contracts. */
    public function initializeTrialLaunchOffers(bool $confirmed = false): array
    {
        if (! $confirmed) {
            throw new RuntimeException('Confirma Básico, la retirada de Agenda Max y la oferta de prueba.');
        }

        return DB::transaction(function () {
            $this->initializeOffers(packages: true, confirmed: true);
            $basic = Plan::where('slug', 'basico')->lockForUpdate()->first();
            if (! $basic) {
                $basic = Plan::create(['slug' => 'basico', 'name' => 'Básico', 'price' => 399,
                    'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
            }
            if ($basic->currency !== 'MXN' || $basic->billing_interval !== 'monthly'
                || Money::cents($basic->price) !== 39900 || ! $basic->is_active) {
                throw new RuntimeException('Definición inesperada de Básico; catálogo conservado.');
            }
            $current = [];
            foreach ($basic->solutions()->with('commercialSolution')->get() as $row) {
                $current[$row->commercialSolution->slug] = (array) $row->limits;
            }
            $expected = self::BASIC_SOLUTIONS;
            ksort($current); ksort($expected);
            if ($current !== $expected) {
                $input = [];
                foreach (self::BASIC_SOLUTIONS as $slug => $limits) {
                    $solution = CommercialSolution::where('slug', $slug)->where('is_active', true)->firstOrFail();
                    $metrics = [];
                    foreach ($limits as $metric => $value) {
                        $metrics[$metric] = ['mode' => 'value', 'value' => (string) $value];
                    }
                    $input[$solution->id] = ['included' => true, 'metrics' => $metrics];
                }
                app(CommercialTerms::class)->savePlan($basic, ['solutions' => $input]);
            }
            $max = Plan::where('slug', 'agenda-max')->lockForUpdate()->first();
            if ($max?->is_active) {
                $max->update(['is_active' => false]);
            }

            return ['basic' => $basic->refresh(), 'retired' => $max?->refresh(),
                'trial' => app(FreeTrial::class)->initializeOffer()];
        });
    }

    public function initialize(): void
    {
        DB::transaction(function () {
            foreach (CommercialCapabilities::CATALOG as $slug => $fields) {
                CommercialSolution::updateOrCreate(['slug' => $slug], $fields + ['is_active' => true]);
            }
        });
    }
}
