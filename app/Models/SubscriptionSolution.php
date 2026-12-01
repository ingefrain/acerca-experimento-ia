<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionSolution extends Model
{
    use Concerns\ValidatesCommercialLimits;

    protected $fillable = ['commercial_solution_id', 'solution_name_snapshot', 'limits_schema_version', 'limits', 'loyalty_tier', 'loyalty_changed_period_start', 'loyalty_initialized_at', 'loyalty_initialized_by', 'loyalty_included_price', 'loyalty_supplement'];

    protected $attributes = ['limits' => '{}', 'limits_schema_version' => 1];

    protected function casts(): array
    {
        return ['limits' => 'object', 'limits_schema_version' => 'integer', 'loyalty_changed_period_start' => 'immutable_datetime', 'loyalty_initialized_at' => 'immutable_datetime', 'loyalty_included_price' => 'decimal:2', 'loyalty_supplement' => 'decimal:2'];
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function commercialSolution()
    {
        return $this->belongsTo(CommercialSolution::class);
    }
}
