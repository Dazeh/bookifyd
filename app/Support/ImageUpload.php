<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores an uploaded photo ready for the web: turned the right way up, shrunk to a sensible
 * size and saved as WebP. A 5 MB phone photo typically becomes 150–400 KB.
 *
 * Needs PHP's GD extension (with WebP). Without it, or for anything GD can't read (and for
 * GIFs, which may be animated), the original file is stored untouched.
 */
class ImageUpload
{
    /** Photos bigger than this many pixels aren't decoded (it would use too much memory). */
    private const MAX_PIXELS = 40_000_000;

    public static function store(UploadedFile $file, string $folder, int $maxSize = 2000, string $disk = 'public'): string
    {
        try {
            if ($webp = static::optimise($file->getRealPath(), $maxSize)) {
                $path = trim($folder, '/').'/'.Str::random(40).'.webp';
                Storage::disk($disk)->put($path, $webp);

                return $path;
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $file->store($folder, $disk);
    }

    /**
     * A browser icon: trimmed to a centred square and saved as a 180 × 180 PNG (the size a
     * phone's home screen wants; browsers shrink it for the tab). Transparency is kept.
     * ICO files, and anything GD can't read, are stored as they are.
     */
    public static function icon(UploadedFile $file, string $folder, string $disk = 'public'): string
    {
        try {
            if ($png = static::square($file->getRealPath(), 180)) {
                $path = trim($folder, '/').'/icon-'.Str::random(32).'.png';
                Storage::disk($disk)->put($path, $png);

                return $path;
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $file->store($folder, $disk);
    }

    /** PNG bytes of the image cropped to a centred square of $size pixels, or null. */
    public static function square(string $path, int $size): ?string
    {
        if (! function_exists('imagepng') || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $info = @getimagesize($path);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true) || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }
        if (! static::ensureMemory($info[0] * $info[1])) {
            return null;
        }

        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image) {
            return null;
        }

        try {
            $image = static::orient($image, $path, $info[2]);
            $width = imagesx($image);
            $height = imagesy($image);
            $side = min($width, $height);

            $square = imagecreatetruecolor($size, $size);
            imagealphablending($square, false);
            imagesavealpha($square, true);
            imagefill($square, 0, 0, imagecolorallocatealpha($square, 0, 0, 0, 127));
            imagecopyresampled($square, $image, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), $size, $size, $side, $side);

            ob_start();
            $ok = imagepng($square, null, 9);
            $bytes = ob_get_clean();

            return $ok && $bytes ? $bytes : null;
        } finally {
            unset($image, $square);
        }
    }

    /** WebP bytes, or null to keep the original. $maxSize is the longest side in pixels. */
    public static function optimise(string $path, int $maxSize): ?string
    {
        if (! function_exists('imagewebp') || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $info = @getimagesize($path);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        // Running out of memory can't be caught, so make sure there's room first.
        if (! static::ensureMemory($info[0] * $info[1])) {
            return null;
        }

        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image) {
            return null;
        }

        try {
            $image = static::orient($image, $path, $info[2]);

            $width = imagesx($image);
            $height = imagesy($image);
            $scale = min(1, $maxSize / max($width, $height));

            if ($scale < 1) {
                $resized = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                imagecopyresampled($resized, $image, 0, 0, 0, 0, imagesx($resized), imagesy($resized), $width, $height);
                $image = $resized;
            } else {
                if (! imageistruecolor($image)) {
                    imagepalettetotruecolor($image);
                }
                imagealphablending($image, false);
                imagesavealpha($image, true);
            }

            ob_start();
            $ok = imagewebp($image, null, 82);
            $bytes = ob_get_clean();

            return $ok && $bytes ? $bytes : null;
        } finally {
            unset($image);   // free the pixels straight away
        }
    }

    /**
     * GD holds about 5 bytes per pixel, and rotating or resizing makes a second copy. Raise the
     * memory limit if needed (up to 512 MB); false if there still isn't enough.
     */
    private static function ensureMemory(int $pixels): bool
    {
        $needed = memory_get_usage() + $pixels * 5 * 2 + 16 * 1024 * 1024;
        $limit = static::bytes((string) ini_get('memory_limit'));

        if ($limit < 0 || $needed <= $limit) {
            return true;
        }

        return $needed <= 512 * 1024 * 1024 && ini_set('memory_limit', (string) (int) ceil($needed / 1024 / 1024).'M') !== false;
    }

    /** "128M" → bytes (-1 = no limit). */
    private static function bytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /** Phones save photos sideways with a note saying which way is up; apply it. */
    private static function orient(\GdImage $image, string $path, int $type): \GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle && ($rotated = imagerotate($image, $angle, 0))) {
            return $rotated;
        }

        return $image;
    }
}
