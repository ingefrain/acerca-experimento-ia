<?php

namespace App\Services;

use App\Models\CommercialSolution;
use App\Models\Plan;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Approved local prelaunch offers. Never rewrites an existing offer or contract. */
class PrelaunchPlanCatalog
{
    public const OFFERS = [
        'presencia' => ['name' => 'Presencia', 'price' => 229, 'solutions' => ['reviews' => [], 'smart-links' => [], 'microsite' => []]],
        'menu-esencial' => ['name' => 'Menú Esencial', 'price' => 129, 'solutions' => ['menu' => ['branch_count' => 1, 'menu_views_monthly' => 1000]]],
        'menu-negocio' => ['name' => 'Menú Negocio', 'price' => 229, 'solutions' => ['menu' => ['branch_count' => 1, 'menu_views_monthly' => 5000]]],
        'agenda' => ['name' => 'Agenda', 'price' => 349, 'solutions' => ['appointments' => ['staff_count' => 3]]],
        'conversion' => ['name' => 'Conversión', 'price' => 449, 'solutions' => ['menu' => ['branch_count' => 1, 'menu_views_monthly' => 5000], 'appointments' => ['staff_count' => 5], 'leads' => []]],
        'pro' => ['name' => 'Pro', 'price' => 649, 'solutions' => ['reviews' => [], 'smart-links' => [], 'microsite' => [], 'menu' => ['branch_count' => 3, 'menu_views_monthly' => 20000], 'appointments' => ['staff_count' => 10], 'leads' => []]],
    ];

    public function create(): void
    {
        DB::transaction(function () {
            if (Plan::exists()) {
                throw new LogicException('El catálogo inicial requiere una tabla de planes vacía.');
            }
            foreach (self::OFFERS as $slug => $offer) {
                $plan = Plan::create(['slug' => $slug, 'name' => $offer['name'], 'price' => $offer['price'],
                    'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
                $input = [];
                foreach ($offer['solutions'] as $capability => $limits) {
                    $solution = CommercialSolution::where('slug', $capability)->where('is_active', true)->firstOrFail();
                    $metrics = [];
                    foreach ($limits as $key => $value) {
                        $metrics[$key] = ['mode' => 'value', 'value' => (string) $value];
                    }
                    $input[$solution->id] = ['included' => true, 'metrics' => $metrics];
                }
                app(CommercialTerms::class)->savePlan($plan, ['solutions' => $input]);
            }
        });
    }
}
