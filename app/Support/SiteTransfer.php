<?php

namespace App\Support;

use App\Models\Shop;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Moves a website design from one shop to another (admin → shop → Website design): straight
 * across, or as a .zip file to download and upload elsewhere (from a local demo to the live site,
 * say).
 *
 * What moves: the template, colours, fonts, header settings and every section with its text and
 * photos. What doesn't: things that belong to the shop it came from. Its search-engine text and
 * icons, its own client quotes, figures and awards, its map pin, featured services and Instagram
 * links. Its name in the text becomes the new shop's name.
 *
 * It lands in the other shop's draft, so their live website only changes once someone publishes.
 */
class SiteTransfer
{
    public const FORMAT = 'bookifyd-website';

    public const VERSION = 1;

    private const MAX_IMAGES = 80;

    private const MAX_IMAGE_BYTES = 8 * 1024 * 1024;

    private const IMAGE_NAME = '/^images\/[A-Za-z0-9_-]{1,80}\.(webp|jpe?g|png|gif)$/';

    /** Copy one shop's design (its draft, or live site if it has no draft) into another's draft. */
    public static function copy(Shop $from, Shop $to): void
    {
        [$design, $images] = static::portable($from);

        static::land($design, $to, fn (string $name) => Storage::disk('public')->get($images[$name]));
    }

    /** A .zip of the design and its photos. Returns the path of a temporary file. */
    public static function export(Shop $from): string
    {
        [$design, $images] = static::portable($from);

        $path = tempnam(sys_get_temp_dir(), 'site').'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('design.json', json_encode([
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'from' => $from->name,
            'exported_at' => now()->toIso8601String(),
            'design' => $design,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        foreach ($images as $name => $source) {
            $zip->addFromString($name, Storage::disk('public')->get($source));
        }
        $zip->close();

        return $path;
    }

    /**
     * Put an exported .zip into a shop's draft. Nothing is unpacked to disk by its own name: only
     * the photos the design uses are read, each checked to be a real image and saved under a new name.
     */
    public static function import(string $zipPath, Shop $to): void
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['importFile' => $message]);

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            $fail('That isn\'t a website design file. Export one from another shop first.');
        }

        try {
            $stat = $zip->statName('design.json');
            $file = $stat && $stat['size'] <= 2 * 1024 * 1024 ? json_decode((string) $zip->getFromName('design.json'), true) : null;
            if (! is_array($file) || ($file['format'] ?? null) !== self::FORMAT || ! is_array($file['design'] ?? null)) {
                $fail('That isn\'t a website design file. Export one from another shop first.');
            }
            if ((int) ($file['version'] ?? 0) > self::VERSION) {
                $fail('That file is from a newer version of the website builder.');
            }

            static::land($file['design'], $to, function (string $name) use ($zip, $fail) {
                $stat = preg_match(self::IMAGE_NAME, $name) ? $zip->statName($name) : false;
                if (! $stat || $stat['size'] > self::MAX_IMAGE_BYTES) {
                    $fail('A photo in the file is missing or too big.');
                }

                return (string) $zip->getFromName($name);
            });
        } finally {
            $zip->close();
        }
    }

    /**
     * The shop's design with everything tied to that shop taken out, and its photos swapped for
     * "images/…" names. Returns [design, name => path on the public disk].
     */
    private static function portable(Shop $from): array
    {
        $site = $from->site(draft: true)->toArray();
        unset($site['seo']);

        $images = [];
        $swap = function (?string $path) use (&$images): ?string {
            if (! $path || ! Storage::disk('public')->exists($path)) {
                return null;
            }
            $name = array_search($path, $images, true);
            if ($name === false) {
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                $name = 'images/'.(count($images) + 1).'.'.(in_array($ext, ['webp', 'jpg', 'jpeg', 'png', 'gif'], true) ? $ext : 'jpg');
                $images[$name] = $path;
            }

            return $name;
        };

        $site['sections'] = array_map(fn ($section) => static::eachImage(static::withoutShopDetails($section, $from), $swap), $site['sections']);

        return [$site, $images];
    }

    /** Store the design in the shop's draft, saving each photo it uses (read through $read) as the shop's own. */
    private static function land(array $design, Shop $to, \Closure $read): void
    {
        $saved = [];
        $count = 0;
        $folder = ShopSite::uploadFolder($to);

        $store = function (?string $name) use (&$saved, &$count, $read, $folder): ?string {
            if (! is_string($name) || $name === '') {
                return null;
            }
            if (isset($saved[$name])) {
                return $saved[$name];
            }
            if (++$count > self::MAX_IMAGES) {
                throw ValidationException::withMessages(['importFile' => 'That design has too many photos.']);
            }

            $bytes = $read($name);
            $info = $bytes !== '' ? @getimagesizefromstring($bytes) : false;
            $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
            if (! $ext) {
                throw ValidationException::withMessages(['importFile' => 'A photo in the file couldn\'t be read.']);
            }

            $path = $folder.'/'.Str::random(40).'.'.$ext;
            Storage::disk('public')->put($path, $bytes);

            return $saved[$name] = $path;
        };

        try {
            $design['sections'] = array_map(fn ($section) => is_array($section) ? static::eachImage($section, $store) : $section, is_array($design['sections'] ?? null) ? $design['sections'] : []);
        } catch (\Throwable $e) {
            Storage::disk('public')->delete(array_values($saved));   // nothing half-done left behind

            throw $e;
        }
        $design['seo'] = $to->site(draft: true)->seo;   // their own search text and icons stay

        $to->forceFill(['site_draft' => ShopSite::fromArray(static::renamed($design, $to), $to)->toArray()])->save();
    }

    /** Run every photo in a section through $map (gallery photos, before & afters, reel covers…). */
    private static function eachImage(array $section, \Closure $map): array
    {
        foreach (ShopSite::SECTIONS[$section['type'] ?? '']['fields'] ?? [] as $key => $field) {
            $value = $section['settings'][$key] ?? null;
            $section['settings'][$key] = match ($field['type']) {
                'image' => $map($value),
                'gallery' => array_values(array_filter(array_map(fn ($img) => ($path = $map($img['path'] ?? null)) ? ['path' => $path] + $img : null, (array) $value))),
                'pairs' => array_map(fn ($pair) => ['before' => $map($pair['before'] ?? null), 'after' => $map($pair['after'] ?? null)] + $pair, (array) $value),
                'reels' => array_map(fn ($reel) => is_array($reel) ? ['cover' => $map($reel['cover'] ?? null)] + $reel : $reel, (array) $value),
                default => $value,
            };
        }

        return $section;
    }

    private static function withoutShopDetails(array $section, Shop $from): array
    {
        foreach (ShopSite::SECTIONS[$section['type']]['fields'] as $key => $field) {
            $section['settings'][$key] = match ($field['type']) {
                // Made for (or about) the other shop.
                'reviews', 'stats', 'awards', 'offers' => [],
                'pin' => null,
                // Their service and their WhatsApp number.
                'service' => null,
                'phone' => '',
                'reels' => array_map(fn ($reel) => ['media' => null] + $reel, $section['settings'][$key] ?? []),
                default => $section['settings'][$key] ?? null,
            };
        }
        $section['_from'] = $from->name;

        return $section;
    }

    /** The old shop's name in headings and text becomes the new one's. */
    private static function renamed(array $design, Shop $to): array
    {
        foreach ($design['sections'] as &$section) {
            $old = is_array($section) && is_string($section['_from'] ?? null) ? $section['_from'] : null;
            unset($section['_from']);
            if (! $old || $old === $to->name) {
                continue;
            }
            foreach ($section['settings'] ?? [] as $key => $value) {
                if (is_string($value)) {
                    $section['settings'][$key] = str_replace($old, $to->name, $value);
                } elseif ($key === 'items' && is_array($value)) {
                    $section['settings'][$key] = array_map(fn ($item) => is_array($item) ? array_map(fn ($v) => is_string($v) ? str_replace($old, $to->name, $v) : $v, $item) : $item, $value);
                }
            }
        }

        return $design;
    }
}
