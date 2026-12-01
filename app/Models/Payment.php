<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use Concerns\BelongsToTenant;

    public const METHODS = ['cash' => 'Efectivo', 'transfer' => 'Transferencia', 'card' => 'Tarjeta', 'other' => 'Otro'];

    protected $fillable = ['origin', 'provider', 'provider_environment', 'provider_account_id', 'provider_payment_id', 'provider_status', 'provider_updated_at', 'organization_id', 'subscription_id', 'charge_id', 'amount', 'currency', 'paid_at', 'payment_method', 'reference', 'concept', 'notes', 'created_by', 'idempotency_key'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'provider_updated_at' => 'immutable_datetime', 'paid_at' => 'immutable_datetime'];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function charge()
    {
        return $this->belongsTo(Charge::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
