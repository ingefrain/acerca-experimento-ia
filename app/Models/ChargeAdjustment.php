<?php

namespace App\Models;

use App\Services\Money;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class ChargeAdjustment extends Model
{
    use Concerns\BelongsToTenant;

    public const UPDATED_AT = null;
    public const KIND_WAIVER = 'waiver';

    protected $fillable = [
        'organization_id', 'charge_id', 'created_by', 'kind', 'amount', 'currency',
        'reason', 'grants_coverage', 'idempotency_key', 'created_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'grants_coverage' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('charge_adjustments_are_immutable'));
        static::deleting(fn () => throw new LogicException('charge_adjustments_are_immutable'));
    }

    public function charge()
    {
        return $this->belongsTo(Charge::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function amountCents(): int
    {
        return Money::cents($this->amount);
    }
}
