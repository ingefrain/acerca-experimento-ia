<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class LoyaltyCard extends Model
{
    use BelongsToTenant;

    protected $attributes = ['visits_count' => 0];

    protected $fillable = ['organization_id', 'loyalty_program_id', 'loyalty_customer_id', 'cycle', 'visits_required', 'visits_count', 'completed_at'];

    protected function casts(): array
    {
        return ['cycle' => 'integer', 'visits_required' => 'integer', 'visits_count' => 'integer', 'completed_at' => 'immutable_datetime', 'scheme_version' => 'integer', 'scheme_snapshot' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $program = LoyaltyProgram::where('organization_id', $model->organization_id)->find($model->loyalty_program_id);
            if ($program) {
                $model->scheme_version = $program->scheme_version;
                $model->scheme_snapshot = ['name' => $program->name, 'primary_color' => $program->primary_color, 'visits_required' => $model->visits_required,
                    'milestones' => $program->milestones()->orderBy('position')->get(['id', 'position', 'description'])->toArray()];
            }
        });
        static::saving(function (self $model) {
            if ($model->exists && ($model->isDirty('scheme_snapshot') || $model->isDirty('scheme_version') || $model->isDirty('visits_required'))) {
                throw ValidationException::withMessages(['scheme_snapshot' => 'El esquema de un ciclo iniciado no puede modificarse.']);
            }
            $program = LoyaltyProgram::where('organization_id', $model->organization_id)->find($model->loyalty_program_id);
            $customer = LoyaltyCustomer::where('organization_id', $model->organization_id)->find($model->loyalty_customer_id);
            if (! $program || ! $customer || $model->cycle < 1 || $model->visits_required < 1 || $model->visits_required > 65535 || $model->visits_count < 0 || $model->visits_count > $model->visits_required) {
                throw ValidationException::withMessages(['loyalty_customer_id' => 'La tarjeta y sus relaciones deben pertenecer a la misma organización y tener valores válidos.']);
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'loyalty_program_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(LoyaltyCustomer::class, 'loyalty_customer_id');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(LoyaltyVisit::class);
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(LoyaltyReward::class);
    }
}
