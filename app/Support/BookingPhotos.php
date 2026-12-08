<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Shop;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Photos a client adds when booking (inspiration for the appointment), if the business allows it.
 *
 * They're personal data, so they're kept on the private disk, never with a public address: the
 * business's team sees them through the dashboard (BookingPhotoController). They're deleted
 * KEEP_DAYS after the appointment, or with the booking or the business.
 */
class BookingPhotos
{
    public const MAX = 3;

    /** Kilobytes. */
    public const MAX_SIZE = 10240;

    public const KEEP_DAYS = 90;

    public const DISK = 'local';

    /** Validation rules for one photo. SVGs aren't allowed (they can carry scripts). */
    public static function rules(): array
    {
        return ['image', 'mimes:jpg,jpeg,png,webp,gif,heic,heif', 'max:'.self::MAX_SIZE];
    }

    /** @param  iterable<UploadedFile>  $files */
    public static function attach(Booking $booking, iterable $files): void
    {
        $paths = [];
        foreach (collect($files)->take(self::MAX) as $file) {
            $paths[] = $file->store(self::folder($booking->shop_id), self::DISK);
        }

        if ($paths = array_values(array_filter($paths))) {
            $booking->update(['photos' => $paths]);
        }
    }

    public static function folder(int $shopId): string
    {
        return "booking-photos/{$shopId}";
    }

    public static function url(Booking $booking, int $index): string
    {
        return route('dashboard.booking-photo', [$booking, $index]);
    }

    public static function delete(Booking $booking): void
    {
        if ($booking->photos) {
            Storage::disk(self::DISK)->delete($booking->photos);
        }
    }

    public static function deleteForShop(Shop $shop): void
    {
        Storage::disk(self::DISK)->deleteDirectory(self::folder($shop->id));
    }

    /** Daily: delete the photos of appointments more than KEEP_DAYS ago. */
    public static function prune(): int
    {
        $count = 0;

        Booking::whereNotNull('photos')->where('starts_at', '<', now()->subDays(self::KEEP_DAYS))
            ->chunkById(200, function ($bookings) use (&$count) {
                foreach ($bookings as $booking) {
                    self::delete($booking);
                    $booking->forceFill(['photos' => null])->saveQuietly();
                    $count++;
                }
            });

        return $count;
    }
}
