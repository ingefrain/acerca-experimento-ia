<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoyaltyVisit extends Model
{
    use BelongsToTenant;

    protected $fillable = ['organization_id', 'loyalty_card_id', 'position', 'idempotency_key', 'visited_at', 'recorded_by', 'voided_at', 'voided_by', 'void_reason'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'visited_at' => 'immutable_datetime', 'voided_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            $card = LoyaltyCard::where('organization_id', $model->organization_id)->find($model->loyalty_card_id);
            if (! $card || $model->position < 1 || $model->position > $card->visits_required || ! Str::isUuid($model->idempotency_key) || ! $model->visited_at) {
                throw ValidationException::withMessages(['loyalty_card_id' => 'La visita debe pertenecer a una tarjeta válida de la organización.']);
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(LoyaltyCard::class, 'loyalty_card_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function reward(): HasOne
    {
        return $this->hasOne(LoyaltyReward::class);
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
