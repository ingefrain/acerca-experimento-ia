<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountRecoveryCode extends Model
{
    protected $guarded = ['*'];
    protected $hidden = ['secret_hash'];
    protected function casts(): array { return ['used_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime']; }
}
