<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountRecoveryCase extends Model
{
    protected $guarded = ['*'];
    protected function casts(): array { return ['revision' => 'integer', 'expires_at' => 'immutable_datetime']; }
}
