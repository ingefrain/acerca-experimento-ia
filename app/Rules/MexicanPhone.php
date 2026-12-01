<?php

namespace App\Rules;

use App\Support\ContactInput;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MexicanPhone implements ValidationRule
{
    public function __construct(private ?string $existing = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Retain legacy values only when editing that same persisted record.
        if (is_string($value) && ($value === ContactInput::phone($this->existing) || preg_match('/\A(?:\+52)?[0-9]{10}\z/', $value))) {
            return;
        }

        $fail('El teléfono debe contener 10 dígitos; también puedes usar +52 seguido de 10 dígitos.');
    }
}
