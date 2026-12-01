<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuMediaVersion extends Model
{
    use BelongsToTenant;

    protected $fillable = ['menu_id', 'mode', 'status', 'pdf_path', 'pdf_upload_token', 'pdf_size', 'pdf_sha256', 'pdf_pages', 'created_by', 'published_at', 'pdf_name', 'pdf_thumbnail_path', 'conversion_state', 'conversion_token', 'conversion_directory', 'conversion_started_at', 'conversion_manifest'];

    protected function casts(): array
    {
        return ['pdf_size' => 'integer', 'pdf_pages' => 'integer', 'published_at' => 'datetime', 'conversion_started_at' => 'datetime', 'conversion_manifest' => 'array'];
    }

    public function hasPdfDerivatives(): bool
    {
        return $this->mode === 'pdf' && $this->conversion_state === 'ready'
            && $this->pdf_pages > 0 && (bool) $this->pdf_thumbnail_path;
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(MenuMediaPage::class, 'menu_media_version_id')->orderBy('sort_order')->orderBy('id');
    }
}
