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

    /** Short form for chart axes and tiles: £950, £1.2K, £14K, £1.1M. */
    public static function compact(int $minor, string $currency = 'gbp'): string
    {
        $symbol = self::SYMBOLS[strtolower($currency)] ?? strtoupper($currency).' ';
        $value = $minor / 100;

        return $symbol.match (true) {
            abs($value) >= 1_000_000 => rtrim(rtrim(number_format($value / 1_000_000, 1), '0'), '.').'M',
            abs($value) >= 10_000 => number_format($value / 1000).'K',
            abs($value) >= 1000 => rtrim(rtrim(number_format($value / 1000, 1), '0'), '.').'K',
            default => number_format($value),
        };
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
