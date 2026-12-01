<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class CommercialSolutionMetrics
{
    public const VERSION = 1;

    public static function forSolution(string $slug): array
    {
        return match ($slug) {
            'loyalty' => ['active_customers' => ['key' => 'active_customers', 'solution' => 'loyalty', 'label' => 'Consumidores activos', 'type' => 'capacity', 'period' => null]],
            'menu' => [
                'branch_count' => ['key' => 'branch_count', 'solution' => 'menu', 'label' => 'Sucursales', 'type' => 'capacity', 'period' => null],
                'menu_views_monthly' => ['key' => 'menu_views_monthly', 'solution' => 'menu', 'label' => 'Vistas mensuales', 'type' => 'usage', 'period' => 'monthly'],
            ],
            'microsite' => ['active_product_sheets' => ['key' => 'active_product_sheets', 'solution' => 'microsite', 'label' => 'Capacidad histórica de fichas (no habilita Fichas de producto)', 'type' => 'capacity', 'period' => null]],
            'product-sheets' => ['active_product_sheets' => ['key' => 'active_product_sheets', 'solution' => 'product-sheets', 'label' => 'Fichas publicadas', 'type' => 'capacity', 'period' => null]],
            'appointments' => ['staff_count' => ['key' => 'staff_count', 'solution' => 'appointments', 'label' => 'Profesionales', 'type' => 'capacity', 'period' => null]],
            default => [],
        };
    }

    public static function validate(string $slug, mixed $limits, int $version = self::VERSION): array
    {
        if ($limits instanceof \stdClass) {
            $limits = (array) $limits;
        }
        if ($version !== self::VERSION || ! is_array($limits) || ($limits !== [] && array_is_list($limits))) {
            throw ValidationException::withMessages(['solutions' => 'El esquema de límites no es válido.']);
        }
        $metrics = self::forSolution($slug);
        foreach ($limits as $key => $value) {
            if (! isset($metrics[$key]) || ($value !== null && (! is_int($value) || $value < 1))) {
                throw ValidationException::withMessages(['solutions' => 'Los límites deben usar métricas de la solución y enteros positivos o Sin límite.']);
            }
        }
        if ($slug === 'loyalty' && array_key_exists('active_customers', $limits) && ! in_array($limits['active_customers'], [500, 1000, null], true)) {
            throw ValidationException::withMessages(['solutions' => 'Fidelización admite 500, 1000 consumidores activos o Sin límite.']);
        }


        if (in_array($slug, ['microsite', 'product-sheets'], true) && array_key_exists('active_product_sheets', $limits) && ! in_array($limits['active_product_sheets'], [100, 500, 2000], true)) {
            throw ValidationException::withMessages(['solutions' => 'Las fichas admiten 100, 500 o 2000 publicadas; una capacidad ausente queda sin definir.']);
        }

        return $limits;
    }
}
