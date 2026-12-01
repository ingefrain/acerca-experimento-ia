<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingEvent extends Model
{
    use Concerns\BelongsToTenant;

    protected $fillable = ['provider', 'provider_environment', 'provider_account_id', 'organization_id', 'provider_event_id', 'deduplication_key', 'topic', 'action', 'resource_id', 'payload', 'status', 'attempts', 'available_at', 'last_error', 'received_at', 'processed_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'attempts' => 'integer', 'available_at' => 'immutable_datetime', 'received_at' => 'immutable_datetime', 'processed_at' => 'immutable_datetime'];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }
}
