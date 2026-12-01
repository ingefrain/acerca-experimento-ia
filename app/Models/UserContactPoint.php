<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserContactPoint extends Model
{
    protected $guarded = ['*'];
    protected $hidden = ['value'];
    protected function casts(): array { return ['value' => 'encrypted']; }
}
