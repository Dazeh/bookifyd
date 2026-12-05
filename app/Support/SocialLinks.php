<?php

namespace App\Support;

use Closure;

/**
 * Instagram, TikTok and Facebook profiles. People can type a full link, a link without
 * https://, or just their handle (with or without @); we store a full https link.
 */
class SocialLinks
{
    public const PLATFORMS = [
        'instagram' => ['label' => 'Instagram', 'hosts' => ['instagram.com'], 'profile' => 'https://www.instagram.com/%s'],
        'tiktok' => ['label' => 'TikTok', 'hosts' => ['tiktok.com'], 'profile' => 'https://www.tiktok.com/@%s'],
        'facebook' => ['label' => 'Facebook', 'hosts' => ['facebook.com', 'fb.com'], 'profile' => 'https://www.facebook.com/%s'],
    ];

    /** The https link for what was typed; '' when blank, null when it can't be understood. */
    public static function normalise(string $platform, ?string $input): ?string
    {
        $input = trim((string) $input);
        if ($input === '') {
            return '';
        }

        $config = self::PLATFORMS[$platform];

        // A handle: "@dazcuts" or "dazcuts".
        if (preg_match('/^@?([A-Za-z0-9._-]{1,60})$/', $input, $m) && ! str_contains($m[1], '..') && ! preg_match('/\.(com|net|org|ie|uk)$/i', $m[1])) {
            return sprintf($config['profile'], $m[1]);
        }

        // A link, with or without the scheme.
        $url = preg_match('#^https?://#i', $input) ? preg_replace('#^http://#i', 'https://', $input) : 'https://'.$input;
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        $matches = collect($config['hosts'])->contains(fn ($h) => $host === $h || str_ends_with($host, '.'.$h));

        return $matches && $path !== '' && filter_var($url, FILTER_VALIDATE_URL) && strlen($url) <= 255 ? $url : null;
    }

    /** Validation rule: the field must be blank or something normalise() understands. */
    public static function rule(string $platform): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($platform) {
            if (self::normalise($platform, is_string($value) ? $value : null) === null) {
                $fail('Enter a '.self::PLATFORMS[$platform]['label'].' username or a link to the profile.');
            }
        };
    }
}
