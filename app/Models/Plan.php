<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    public const INTERVALS = ['monthly' => 'Mensual', 'yearly' => 'Anual', 'one_time' => 'Pago único'];

    protected $fillable = ['name', 'slug', 'description', 'billing_interval', 'price', 'currency', 'is_active'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_active' => 'boolean', 'is_featured' => 'boolean'];
    }

    public function scopeCommercialOrder(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->orderByDesc('is_featured')->orderBy('name')->orderBy('id');
    }

    public function billingVersions()
    {
        return $this->hasMany(BillingPlanVersion::class);
    }

    public function solutions()
    {
        return $this->hasMany(PlanSolution::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }
}
