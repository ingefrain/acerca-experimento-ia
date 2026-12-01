<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Organization extends Model
{
    public function acquirer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acquired_by');
    }
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
    use BelongsToTenant;

    protected $attributes = ['is_active' => true, 'mercadopago_checkout_blocked' => false];

    protected $fillable = [
        'name', 'slug', 'business_type', 'contact_name', 'phone', 'email',
        'address', 'notes', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_permanent_demo' => 'boolean', 'is_active' => 'boolean', 'requires_customer_confirmation' => 'boolean', 'setup_verifications' => 'array', 'setup_completed_at' => 'immutable_datetime',
            'mercadopago_checkout_blocked' => 'boolean', 'mercadopago_checkout_blocked_at' => 'immutable_datetime'];
    }

    public function mercadoPagoCheckoutBlocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mercadopago_checkout_blocked_by');
    }

    public function loyaltyProgram(): HasOne
    {
        return $this->hasOne(LoyaltyProgram::class);
    }

    public function loyaltyCustomers(): HasMany
    {
        return $this->hasMany(LoyaltyCustomer::class);
    }

    public function loyaltyCards(): HasMany
    {
        return $this->hasMany(LoyaltyCard::class);
    }

    public function loyaltyVisits(): HasMany
    {
        return $this->hasMany(LoyaltyVisit::class);
    }

    public function loyaltyRewards(): HasMany
    {
        return $this->hasMany(LoyaltyReward::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function smartLinks(): HasMany
    {
        return $this->hasMany(SmartLink::class);
    }

    public function microsites(): HasMany
    {
        return $this->hasMany(Microsite::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function staffMembers(): HasMany
    {
        return $this->hasMany(StaffMember::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function workingHours(): HasMany
    {
        return $this->hasMany(WorkingHour::class);
    }

    public function scheduleBlocks(): HasMany
    {
        return $this->hasMany(ScheduleBlock::class);
    }

    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot(['role', 'is_active'])->withTimestamps();
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function currentSubscription()
    {
        return $this->hasOne(Subscription::class)->effectiveCurrent();
    }

    public function charges()
    {
        return $this->hasMany(Charge::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function leads()
    {
        return $this->hasMany(Lead::class);
    }

    public function internalNotes()
    {
        return $this->hasMany(OrganizationNote::class);
    }

    public function followups()
    {
        return $this->hasMany(OrganizationFollowup::class);
    }

    public function analyticsEvents()
    {
        return $this->hasMany(AnalyticsEvent::class);
    }
}
