<?php

namespace App\Support;

/** WCAG contrast helpers for #rrggbb colours. */
class Color
{
    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function ($pair) {
            $c = hexdec($pair) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /** Contrast ratio, 1 (none) to 21 (black on white). */
    public static function contrast(string $a, string $b): float
    {
        [$hi, $lo] = [max(static::luminance($a), static::luminance($b)), min(static::luminance($a), static::luminance($b))];

        return ($hi + 0.05) / ($lo + 0.05);
    }

    /** Black or white, whichever is easier to read on the given background. */
    public static function readableOn(string $background): string
    {
        return static::contrast('#ffffff', $background) >= static::contrast('#000000', $background) ? '#ffffff' : '#000000';
    }
}
