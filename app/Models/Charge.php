<?php

namespace App\Models;

use App\Services\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Charge extends Model
{
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
    use Concerns\BelongsToTenant;

    protected $fillable = ['created_by', 'kind', 'period_start', 'period_end', 'provider', 'provider_environment', 'provider_account_id', 'provider_invoice_id', 'provider_invoice_status', 'provider_updated_at', 'organization_id', 'subscription_id', 'amount', 'currency', 'due_date', 'status', 'concept', 'loyalty_surcharge_snapshot'];

    protected $attributes = ['loyalty_surcharge_snapshot' => 0];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'loyalty_surcharge_snapshot' => 'decimal:2', 'period_start' => 'immutable_datetime', 'period_end' => 'immutable_datetime', 'provider_updated_at' => 'immutable_datetime', 'due_date' => 'immutable_date'];
    }

    public function contractualCents(Subscription $subscription): int
    {
        return Money::cents($subscription->amount) + Money::cents($this->loyalty_surcharge_snapshot);
    }

    protected static function booted(): void
    {
        static::creating(fn (self $charge) => \App\Services\PermanentDemo::assertBillable($charge->organization_id));
        static::updating(function (self $charge) {
            if ($charge->isDirty('loyalty_surcharge_snapshot')) {
                throw ValidationException::withMessages(['charge' => 'El suplemento congelado del cargo no puede modificarse.']);
            }
        });
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function adjustments()
    {
        return $this->hasMany(ChargeAdjustment::class);
    }

    public function billingOperations()
    {
        return $this->hasMany(BillingOperation::class);
    }

    public function balanceCents(): int
    {
        if (array_key_exists('balance_amount', $this->attributes)) {
            return Money::cents(number_format((float) $this->balance_amount, 2, '.', ''));
        }

        return $this->status === 'cancelled' ? 0 : Money::cents($this->amount)
            - $this->payments->sum(fn ($p) => Money::cents($p->amount))
            - $this->adjustments->sum(fn ($adjustment) => $adjustment->amountCents());
    }

    public function paidCents(): int
    {
        return array_key_exists('paid_amount', $this->attributes)
            ? Money::cents(number_format((float) $this->paid_amount, 2, '.', ''))
            : $this->payments->sum(fn ($p) => Money::cents($p->amount));
    }

    public function displayStatus(): string
    {
        $status = $this->effectiveStatus();

        if ($status === 'paid' && $this->adjustedCents() > 0) {
            return $this->paidCents() > 0 ? 'adjusted' : 'waived';
        }

        return $status === 'pending' && $this->paidCents() > 0 ? 'partial' : $status;
    }

    public function adjustedCents(): int
    {
        return array_key_exists('adjusted_amount', $this->attributes)
            ? Money::cents(number_format((float) $this->adjusted_amount, 2, '.', ''))
            : $this->adjustments->sum(fn ($adjustment) => $adjustment->amountCents());
    }

    public function isDirectlyEditable(): bool
    {
        return $this->status !== 'cancelled'
            && $this->paidCents() === 0
            && $this->adjustments()->doesntExist()
            && ! $this->period_start
            && ! $this->period_end
            && blank($this->provider)
            && blank($this->provider_environment)
            && blank($this->provider_account_id)
            && blank($this->provider_invoice_id);
    }

    public function effectiveStatus(): string
    {
        if ($this->status === 'cancelled') {
            return 'cancelled';
        }
        if ($this->balanceCents() === 0) {
            return 'paid';
        }

        return $this->due_date->toDateString() < now(config('acerca.timezone'))->toDateString() ? 'overdue' : 'pending';
    }
}
