<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class LoyaltyBinding extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected $hidden = ['confirmation_number', 'display_code', 'browser_hash', 'ip_hash', 'proposed_name', 'proposed_phone', 'privacy_evidence', 'privacy_history'];

    protected function casts(): array
    {
        return ['confirmation_number' => 'encrypted', 'confirmation_options' => 'array', 'confirmation_failed_at' => 'immutable_datetime', 'proposed_name' => 'encrypted', 'proposed_phone' => 'encrypted', 'privacy_evidence' => 'array', 'privacy_history' => 'array',
            'expires_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime', 'consumed_at' => 'immutable_datetime',
            'access_expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'purged_at' => 'immutable_datetime'];
    }

    public function customer()
    {
        return $this->belongsTo(LoyaltyCustomer::class, 'loyalty_customer_id');
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
