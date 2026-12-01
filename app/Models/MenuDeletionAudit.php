<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MenuDeletionAudit extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'cleanup_paths' => 'array', 'cleaned_at' => 'datetime'];
    }
}
