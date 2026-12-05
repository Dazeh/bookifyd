<?php

namespace App\Support;

use App\Models\Shop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Turns a shop's address into a map position, using OpenStreetMap's free address search
 * (Nominatim). Only used when an owner asks for it in the website builder, which keeps well
 * inside Nominatim's fair-use limit (one lookup a second, cached).
 */
class Geocoder
{
    /** [latitude, longitude] for a shop's address, or null if it can't be found. */
    public static function forShop(Shop $shop): ?array
    {
        // The full address first, then looser versions (Eircodes and some street names aren't always known).
        return static::find(
            $shop->fullAddress(),
            implode(', ', array_filter([$shop->address_line1, $shop->city])),
            $shop->postcode,
            $shop->city,
        );
    }

    /** The first of these searches that finds somewhere. */
    public static function find(?string ...$queries): ?array
    {
        foreach (array_unique(array_filter(array_map(fn ($q) => trim((string) $q), $queries))) as $query) {
            if ($found = static::lookup($query)) {
                return $found;
            }
        }

        return null;
    }

    private static function lookup(string $query): ?array
    {
        return Cache::remember('geocode:'.md5(mb_strtolower($query)), now()->addDays(30), function () use ($query) {
            try {
                $response = Http::timeout(6)
                    ->withHeaders(['User-Agent' => config('app.name').' website builder ('.config('app.url').')'])
                    ->get('https://nominatim.openstreetmap.org/search', ['q' => $query, 'format' => 'jsonv2', 'limit' => 1]);
            } catch (\Throwable $e) {
                report($e);

                return null;
            }

            $hit = $response->successful() ? ($response->json()[0] ?? null) : null;

            return isset($hit['lat'], $hit['lon']) ? [round((float) $hit['lat'], 6), round((float) $hit['lon'], 6)] : null;
        }) ?: null;
    }
}
