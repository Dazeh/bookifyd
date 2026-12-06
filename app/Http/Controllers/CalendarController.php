<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Staff;
use App\Support\Ics;
use Illuminate\Http\Response;

class CalendarController extends Controller
{
    /** "Add to calendar" for Apple Calendar, Outlook and the rest: the booking as a calendar file. */
    public function booking(Booking $booking): Response
    {
        return $this->ics(Ics::forBooking($booking, cancelled: $booking->status === BookingStatus::Cancelled), 'appointment-'.$booking->reference.'.ics');
    }

    /**
     * A team member's bookings, as a calendar they subscribe to (Google, Apple, Outlook check
     * it for changes). The address is private: the token is the only key.
     */
    public function staff(string $token): Response
    {
        $staff = Staff::with('shop')->where('calendar_token', $token)->where('is_active', true)->firstOrFail();

        $bookings = Booking::with('customer', 'service', 'extras')
            ->where('staff_id', $staff->id)
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::PendingPayment])
            ->where('starts_at', '>=', now()->subDays(30))
            ->where('starts_at', '<=', now()->addDays(365))
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (Booking $b) => $b->status !== BookingStatus::PendingPayment || $b->hold_expires_at?->isFuture());

        return $this->ics(Ics::forStaff($staff, $bookings), 'bookings.ics', inline: true);
    }

    private function ics(string $body, string $filename, bool $inline = false): Response
    {
        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$filename.'"',
            'Cache-Control' => 'private, max-age=300',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
