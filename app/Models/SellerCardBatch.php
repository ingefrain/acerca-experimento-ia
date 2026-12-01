<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SellerCardBatch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['seller_id' => 'integer'];
    }

    public function cards()
    {
        return $this->hasMany(SellerCard::class, 'batch_id');
    }

    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_id');
    }
}
