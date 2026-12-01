<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UnusedUserEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (User::whereRaw('LOWER(email) = ?', [mb_strtolower($value)])->exists()) {
            $fail('Este correo ya tiene una cuenta. El equipo interno puede vincular la cuenta existente.');
        }
    }
}
