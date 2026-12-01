<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuMediaPage extends Model
{
    use BelongsToTenant;

    protected $fillable = ['menu_media_version_id', 'upload_token', 'image_path', 'width', 'height', 'file_size', 'sort_order'];

    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer', 'file_size' => 'integer', 'sort_order' => 'integer'];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(MenuMediaVersion::class, 'menu_media_version_id');
    }
}
