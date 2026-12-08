<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Support\BookingPhotos;
use App\Support\CurrentShop;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** A client's booking photo, for the business's team only (staff limited to their own bookings see only those). */
class BookingPhotoController extends Controller
{
    public function __invoke(Booking $booking, int $index): Response
    {
        abort_unless($booking->shop_id === CurrentShop::get()?->id, 404);

        $onlyStaff = CurrentShop::onlyStaffId();
        abort_if($onlyStaff !== null && $booking->staff_id !== $onlyStaff, 404);

        $path = $booking->photos[$index] ?? null;
        abort_unless($path && Storage::disk(BookingPhotos::DISK)->exists($path), 404);

        return Storage::disk(BookingPhotos::DISK)->response($path, headers: [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
        ]);
    }
}
