<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class LoyaltyConsumerDevice extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected $hidden = ['token_hash', 'last_rotation_key'];

    protected function casts(): array
    {
        return ['generation' => 'integer', 'enrolled_at' => 'immutable_datetime', 'issued_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'last_used_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }

    public function customer()
    {
        return $this->belongsTo(LoyaltyCustomer::class, 'loyalty_customer_id');
    }

    public function binding()
    {
        return $this->belongsTo(LoyaltyBinding::class, 'loyalty_binding_id');
    }
}
