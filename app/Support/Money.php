<?php

namespace App\Support;

class Money
{
    private const SYMBOLS = ['gbp' => '£', 'eur' => '€', 'usd' => '$', 'aud' => 'A$', 'cad' => 'C$'];

    public static function format(int $minor, string $currency = 'gbp'): string
    {
        $symbol = self::SYMBOLS[strtolower($currency)] ?? strtoupper($currency).' ';
        $value = $minor / 100;

        return $symbol.(fmod($value, 1.0) === 0.0 ? number_format($value) : number_format($value, 2));
    }

    /** Parse "12.50" / "£12.50" into minor units. */
    public static function toMinor(string|int|float|null $amount): int
    {
        $clean = preg_replace('/[^0-9.]/', '', (string) $amount);

        return (int) round(((float) $clean) * 100);
    }

    public static function toMajor(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }
}
