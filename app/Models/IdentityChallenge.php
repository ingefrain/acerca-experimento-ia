<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdentityChallenge extends Model
{
    protected $guarded = ['*'];
    protected $hidden = ['token_hash', 'destination'];
    protected function casts(): array { return ['destination' => 'encrypted', 'credential_version' => 'integer', 'expires_at' => 'immutable_datetime', 'used_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime']; }
}
