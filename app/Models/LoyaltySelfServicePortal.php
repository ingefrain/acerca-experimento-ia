<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class LoyaltySelfServicePortal extends Model
{
    use BelongsToTenant;

    protected $fillable = ['organization_id', 'is_enabled'];

    protected $attributes = ['is_enabled' => false];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $portal) {
            $portal->code = bin2hex(random_bytes(24));
        });
        static::updating(function (self $portal) {
            if ($portal->isDirty(['code', 'organization_id'])) {
                throw ValidationException::withMessages(['portal' => 'La identidad del portal es permanente.']);
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
