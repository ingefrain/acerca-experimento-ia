<?php

namespace App\Support;

class ContactInput
{
    public static function phone(mixed $value): mixed
    {
        return is_string($value) ? preg_replace('/[\s()\-]+/u', '', $value) : $value;
    }

    public static function normalize(array $input): array
    {
        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $input[$key] = self::normalize($value);
            } elseif (is_string($value) && preg_match('/(^|_)(email|phone)$/', $key)) {
                $value = trim($value);
                $input[$key] = $value === '' ? null : (str_ends_with($key, 'email') ? mb_strtolower($value) : self::phone($value));
            }
        }

        return $input;
    }
}
