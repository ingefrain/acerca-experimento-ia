<?php

namespace App\Services;

class Money
{
    public static function cents(string|int $amount): int
    {
        $value = trim((string) $amount);
        if (! preg_match('/\A([+-]?)(\d+)(?:\.(\d{0,2}))?\z/', $value, $parts)) {
            throw new \InvalidArgumentException('Money requires a decimal amount with at most two fractional digits.');
        }
        $whole = ltrim($parts[2], '0') ?: '0';
        $fraction = (int) str_pad($parts[3] ?? '', 2, '0');
        $limit = (string) intdiv(PHP_INT_MAX - $fraction, 100);
        if (strlen($whole) > strlen($limit) || (strlen($whole) === strlen($limit) && strcmp($whole, $limit) > 0)) {
            throw new \InvalidArgumentException('Money amount exceeds integer precision.');
        }
        $cents = (int) $whole * 100 + $fraction;

        return $parts[1] === '-' ? -$cents : $cents;
    }

    public static function format(int $cents): string
    {
        return '$'.number_format($cents / 100, 2).' MXN';
    }
}
