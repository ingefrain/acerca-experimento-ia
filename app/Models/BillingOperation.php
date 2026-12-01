<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class BillingOperation extends Model
{
    use Concerns\BelongsToTenant;

    public const KIND_CREATE_CHECKOUT = 'create_checkout';

    public const ACTIVE_CHECKOUT_STATUSES = ['pending', 'processing', 'uncertain'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'organization_id', 'charge_id', 'subscription_id', 'billing_plan_version_id', 'provider', 'provider_environment', 'provider_account_id', 'kind', 'status', 'idempotency_key', 'provider_resource_id', 'request_data', 'attempts', 'next_attempt_at', 'last_error', 'completed_at'];

    protected static function booted(): void
    {
        static::saving(function (BillingOperation $operation) {
            if ($operation->kind === self::KIND_CREATE_CHECKOUT && ! $operation->charge_id) {
                throw new LogicException('create_checkout_requires_charge');
            }
        });
    }

    protected function casts(): array
    {
        return ['request_data' => 'array', 'attempts' => 'integer', 'next_attempt_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function charge()
    {
        return $this->belongsTo(Charge::class);
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function planVersion()
    {
        return $this->belongsTo(BillingPlanVersion::class, 'billing_plan_version_id');
    }

    public function scopeActiveCheckout(Builder $query): Builder
    {
        return $query->where('kind', self::KIND_CREATE_CHECKOUT)->whereIn('status', self::ACTIVE_CHECKOUT_STATUSES);
    }
}
