<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoyaltyReward extends Model
{
    use BelongsToTenant;

    protected $fillable = ['organization_id', 'loyalty_program_id', 'loyalty_card_id', 'loyalty_milestone_id', 'loyalty_visit_id', 'position', 'description_snapshot', 'earned_at', 'redeemed_at', 'redeemed_by', 'redemption_idempotency_key', 'invalidated_at'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'earned_at' => 'immutable_datetime', 'redeemed_at' => 'immutable_datetime', 'invalidated_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            $card = LoyaltyCard::where('organization_id', $model->organization_id)->find($model->loyalty_card_id);
            $milestone = LoyaltyMilestone::where('organization_id', $model->organization_id)->find($model->loyalty_milestone_id);
            $visit = LoyaltyVisit::where('organization_id', $model->organization_id)->find($model->loyalty_visit_id);
            if (! $card || ! $milestone || ! $visit || (int) $card->loyalty_program_id !== (int) $model->loyalty_program_id
                || (int) $milestone->loyalty_program_id !== (int) $model->loyalty_program_id
                || (int) $visit->loyalty_card_id !== (int) $card->id
                || $milestone->position !== $model->position || $visit->position !== $model->position
                || trim((string) $model->description_snapshot) === '' || ! $model->earned_at
                || ($model->redeemed_at && $model->redeemed_at < $model->earned_at)
                || ($model->invalidated_at && $model->redeemed_at)
                || ($model->redemption_idempotency_key && ! Str::isUuid($model->redemption_idempotency_key))) {
                throw ValidationException::withMessages(['loyalty_card_id' => 'La recompensa debe coincidir con el programa, tarjeta, hito y visita de la organización.']);
            }
            if ($model->exists && $model->isDirty('description_snapshot')) {
                throw ValidationException::withMessages(['description_snapshot' => 'La descripción histórica no puede modificarse.']);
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

    public function card(): BelongsTo
    {
        return $this->belongsTo(LoyaltyCard::class, 'loyalty_card_id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(LoyaltyMilestone::class, 'loyalty_milestone_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(LoyaltyVisit::class, 'loyalty_visit_id');
    }

    public function redeemedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'redeemed_by');
    }
}
