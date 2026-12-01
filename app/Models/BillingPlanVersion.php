<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingPlanVersion extends Model
{
    protected $fillable = ['plan_id', 'provider', 'provider_environment', 'provider_account_id', 'provider_plan_id', 'version', 'amount', 'currency', 'billing_interval', 'trial_days', 'is_active'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'is_active' => 'boolean', 'trial_days' => 'integer'];
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class, 'provider_plan_version_id');
    }
}
