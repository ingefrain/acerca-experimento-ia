<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeAccessInvitation extends Model
{
    protected $guarded = ['*'];
    protected $hidden = ['token_hash', 'recipient'];
    protected function casts(): array { return ['recipient' => 'encrypted', 'revision' => 'integer', 'expires_at' => 'immutable_datetime', 'used_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'sent_at' => 'immutable_datetime', 'identity_checked_at' => 'immutable_datetime']; }
}
