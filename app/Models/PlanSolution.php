<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanSolution extends Model
{
    use Concerns\ValidatesCommercialLimits;

    protected $fillable = ['commercial_solution_id', 'limits_schema_version', 'limits'];

    protected $attributes = ['limits' => '{}', 'limits_schema_version' => 1];

    protected function casts(): array
    {
        return ['limits' => 'object', 'limits_schema_version' => 'integer'];
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function commercialSolution()
    {
        return $this->belongsTo(CommercialSolution::class);
    }
}
