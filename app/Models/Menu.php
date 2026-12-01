<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Menu extends Model
{
    use BelongsToTenant;

    protected $fillable = ['organization_id', 'branch_id', 'slug', 'name', 'description', 'currency', 'is_active', 'display_mode', 'published_media_version_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(MenuCategory::class);
    }

    public function items()
    {
        return $this->hasManyThrough(MenuItem::class, MenuCategory::class);
    }

    public function mediaVersions(): HasMany
    {
        return $this->hasMany(MenuMediaVersion::class);
    }

    public function publishedMediaVersion(): BelongsTo
    {
        return $this->belongsTo(MenuMediaVersion::class, 'published_media_version_id');
    }
}
