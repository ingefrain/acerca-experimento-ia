<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CommercialSolution extends Model
{
    public const LAYERS = ['adquisicion' => 'Adquisición', 'conversion' => 'Conversión', 'retencion' => 'Retención', 'automatizacion' => 'Automatización'];

    protected $fillable = ['name', 'slug', 'commercial_layer', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $solution) {
            if (! isset(self::LAYERS[$solution->commercial_layer])) {
                throw ValidationException::withMessages(['commercial_layer' => 'Selecciona una capa válida.']);
            }
            // Identifiers remain stable even if an offer is removed or a payment is pending.
            if ($solution->exists && $solution->isDirty('slug')) {
                throw ValidationException::withMessages(['slug' => 'El identificador de una solución creada es permanente.']);
            }
        });
    }

    public function planSolutions()
    {
        return $this->hasMany(PlanSolution::class);
    }

    public function levels()
    {
        return $this->hasMany(CommercialServiceLevel::class);
    }

    public function subscriptionSolutions()
    {
        return $this->hasMany(SubscriptionSolution::class);
    }
}
