<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class LoyaltyMilestone extends Model
{
    use BelongsToTenant;

    protected $fillable = ['organization_id', 'loyalty_program_id', 'position', 'description', 'is_current'];

    protected $attributes = ['is_current' => true];

    protected function casts(): array
    {
        return ['position' => 'integer', 'is_current' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            $program = LoyaltyProgram::where('organization_id', $model->organization_id)->find($model->loyalty_program_id);
            if (! $program || $model->position < 1 || ($model->is_current && $model->position > $program->visits_required) || trim((string) $model->description) === '') {
                throw ValidationException::withMessages(['position' => 'El hito debe pertenecer al programa y estar dentro de la tarjeta.']);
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

    public function rewards(): HasMany
    {
        return $this->hasMany(LoyaltyReward::class);
    }
}
