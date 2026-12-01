<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Microsite extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'organization_id', 'branch_id', 'slug', 'title', 'description',
        'logo_path', 'cover_path', 'primary_color', 'secondary_color', 'is_active',
        'kind', 'creator_name', 'materials', 'dimensions', 'additional_information', 'photos',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'photos' => 'array'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(MicrositeLink::class);
    }
}
