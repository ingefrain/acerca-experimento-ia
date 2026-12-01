<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    public function isCommercialExecutive(): bool
    {
        return ! $this->is_super_admin && $this->internal_role === 'commercial_executive';
    }

    protected $attributes = ['is_active' => true, 'is_super_admin' => false];

    protected static function booted(): void
    {
        static::updating(function (User $user) {
            if ($user->isDirty(['is_super_admin', 'internal_role', 'is_active'])) {
                $user->remember_token = \Illuminate\Support\Str::random(60);
            }
        });
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_super_admin' => 'boolean',
            'is_active' => 'boolean',
            'activation_pending' => 'boolean',
            'welcome_seen_at' => 'immutable_datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'credential_version' => 'integer',
        ];
    }

    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)->withPivot(['role', 'is_active'])->withTimestamps();
    }

    public function acquiredOrganizations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Organization::class, 'acquired_by');
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\AccountPasswordReset($token));
    }

    public function latestActivation()
    {
        return $this->hasOne(AccountActivation::class)->latestOfMany();
    }
}
