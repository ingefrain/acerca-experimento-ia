<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeAccessIdentifier extends Model
{
    protected $guarded = ['*'];
    protected function casts(): array { return ['revision' => 'integer']; }
}
