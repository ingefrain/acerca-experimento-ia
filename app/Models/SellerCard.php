<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SellerCard extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['revision' => 'integer'];
    }

    public function batch()
    {
        return $this->belongsTo(SellerCardBatch::class, 'batch_id');
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }
}
