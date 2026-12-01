<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\ContactInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class LoyaltyCustomer extends Model
{
    use BelongsToTenant;

    protected $fillable = ['organization_id', 'name', 'phone_normalized', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected $hidden = ['public_token'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            $phone = self::normalizePhone((string) $model->phone_normalized);
            if (! preg_match('/\\A[0-9]{10}\\z/', $phone)) {
                throw ValidationException::withMessages(['phone_normalized' => 'El teléfono debe contener 10 dígitos mexicanos.']);
            }
            $model->phone_normalized = $phone;
            if (trim((string) $model->name) === '') {
                throw ValidationException::withMessages(['name' => 'El nombre es obligatorio.']);
            }
        });
    }

    public static function normalizePhone(string $phone): string
    {
        $phone = ContactInput::phone(trim($phone));

        return preg_match('/\A\+52([0-9]{10})\z/', $phone, $match) ? $match[1] : $phone;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function cards(): HasMany
    {
        return $this->hasMany(LoyaltyCard::class);
    }
}
