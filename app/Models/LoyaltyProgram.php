<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class LoyaltyProgram extends Model
{
    use BelongsToTenant;

    protected $fillable = ['organization_id', 'visits_required', 'name', 'primary_color', 'scheme_version', 'logo_path'];

    protected $attributes = ['scheme_version' => 1];

    protected function casts(): array
    {
        return ['visits_required' => 'integer', 'scheme_version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            if ($model->visits_required < 1 || $model->visits_required > 65535) {
                throw ValidationException::withMessages(['visits_required' => 'La tarjeta debe tener entre 1 y 65535 visitas.']);
            }
        });
    }

    public function logoUrl(): ?string
    {
        return app(\App\Services\ImageProcessor::class)->isManaged($this->logo_path, 'loyalty/'.$this->organization_id.'/logo')
            ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->logo_path) : null;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(LoyaltyMilestone::class)->where('is_current', true);
    }

    public function cards(): HasMany
    {
        return $this->hasMany(LoyaltyCard::class);
    }
}
