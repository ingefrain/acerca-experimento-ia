<?php

namespace App\Models\Concerns;

use App\Models\CommercialSolution;
use App\Services\CommercialSolutionMetrics;

trait ValidatesCommercialLimits
{
    public static function bootValidatesCommercialLimits(): void
    {
        static::saving(function ($row) {
            $solution = CommercialSolution::findOrFail($row->commercial_solution_id);
            $limits = CommercialSolutionMetrics::validate($solution->slug, $row->limits, $row->limits_schema_version);
            // Cast to object so an empty map persists as {}, never [].
            $row->limits = (object) $limits;
        });
    }
}
