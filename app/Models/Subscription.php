<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    use Concerns\BelongsToTenant;

    public const STATUSES = ['trial' => 'Prueba', 'active' => 'Activa', 'past_due' => 'Pago vencido', 'suspended' => 'Suspendida', 'cancelled' => 'Cancelada', 'expired' => 'Vencida'];

    protected $fillable = ['is_free_trial', 'trial_subscription_id', 'organization_id', 'plan_id', 'is_current', 'status', 'starts_at', 'renews_at', 'ends_at', 'amount', 'currency', 'billing_interval', 'notes', 'billing_mode', 'provider', 'provider_environment', 'provider_account_id', 'provider_plan_version_id', 'provider_subscription_id', 'provider_status', 'external_reference', 'provider_updated_at', 'provider_next_payment_at', 'paid_through', 'trial_ends_at', 'grace_ends_at', 'cancel_at_period_end', 'cancel_requested_at', 'cancelled_at', 'last_synced_at'];

    protected function casts(): array
    {
        return ['trial_offer_plan_id' => 'integer', 'trial_offer_revision' => 'integer', 'is_free_trial' => 'boolean', 'commercial_terms_confirmed_at' => 'immutable_datetime', 'is_current' => 'boolean', 'starts_at' => 'immutable_datetime', 'renews_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'amount' => 'decimal:2', 'cancel_at_period_end' => 'boolean', 'provider_updated_at' => 'immutable_datetime', 'provider_next_payment_at' => 'immutable_datetime', 'paid_through' => 'immutable_datetime', 'trial_ends_at' => 'immutable_datetime', 'grace_ends_at' => 'immutable_datetime', 'cancel_requested_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime', 'last_synced_at' => 'immutable_datetime'];
    }

    // A paid future contract reserves coverage; until then its original trial
    // remains effective. This also applies to eager-loaded public resources.
    public function scopeEffectiveCurrent($query)
    {
        return $query->where(function ($query) {
            $query->where(function ($current) {
                $current->where('is_current', true)->where(function ($started) {
                    $started->whereNull('trial_subscription_id')->orWhere('starts_at', '<=', now());
                });
            })->orWhereIn('subscriptions.id', function ($scheduled) {
                $scheduled->select('trial_subscription_id')->from('subscriptions as scheduled')
                    ->where('scheduled.is_current', true)->whereNotNull('scheduled.trial_subscription_id')
                    ->where('scheduled.starts_at', '>', now());
            });
        });
    }

    public function providerPlanVersion()
    {
        return $this->belongsTo(BillingPlanVersion::class, 'provider_plan_version_id');
    }

    public function solutions()
    {
        return $this->hasMany(SubscriptionSolution::class);
    }

    public function commercialTermsConfirmedBy()
    {
        return $this->belongsTo(User::class, 'commercial_terms_confirmed_by');
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function trialOffer()
    {
        return $this->belongsTo(Plan::class, 'trial_offer_plan_id');
    }

    public function charges()
    {
        return $this->hasMany(Charge::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}
