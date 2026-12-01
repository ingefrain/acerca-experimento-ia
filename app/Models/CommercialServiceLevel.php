<?php

namespace App\Models;

use App\Services\CommercialSolutionMetrics;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CommercialServiceLevel extends Model
{
    protected $fillable = ['key', 'name', 'metric', 'capacity', 'monthly_price', 'is_active'];

    protected function casts(): array
    {
        return ['capacity' => 'integer', 'monthly_price' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function commercialSolution() { return $this->belongsTo(CommercialSolution::class); }

    protected static function booted(): void
    {
        static::saving(function (self $level) {
            $solution = $level->commercialSolution()->firstOrFail();
            if ($level->exists && ($level->isDirty('key') || $level->isDirty('commercial_solution_id'))) {
                throw ValidationException::withMessages(['level' => 'La identidad comercial del nivel es permanente.']);
            }
            CommercialSolutionMetrics::validate($solution->slug, [$level->metric => $level->capacity]);
            if ($solution->slug === 'loyalty') {
                $capacities = ['essential' => 500, 'business' => 1000, 'unlimited' => null];
                if (! array_key_exists($level->key, $capacities) || $level->metric !== 'active_customers' || $level->capacity !== $capacities[$level->key]) {
                    throw ValidationException::withMessages(['capacity' => 'Conserva la capacidad correspondiente al nivel de Fidelización.']);
                }
            }
            if (! is_numeric($level->monthly_price) || $level->monthly_price < 0) {
                throw ValidationException::withMessages(['monthly_price' => 'Introduce un precio válido.']);
            }
        });
    }
}
