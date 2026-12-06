<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Notifications\ReviewRequest;
use Illuminate\Console\Command;

/**
 * Asks clients to rate their visit a few hours after it. Only for appointments that happened
 * (not cancelled or marked no-show), once per booking, and no more than once a month per client.
 */
class SendReviewRequests extends Command
{
    protected $signature = 'bookings:request-reviews';

    protected $description = 'Email clients a few hours after their appointment asking for a review';

    /** Wait this long after the appointment ends, so it isn't sent while they're still in the chair (or if it ran over). */
    public const HOURS_AFTER = 3;

    /** Don't ask the same client again within this many days. */
    public const QUIET_DAYS = 30;

    public function handle(): int
    {
        $bookings = Booking::with('shop', 'service', 'staff', 'customer')
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed])
            ->whereNull('review_requested_at')
            ->whereBetween('ends_at', [now()->subDays(2), now()->subHours(self::HOURS_AFTER)])
            ->whereDoesntHave('review')
            ->whereHas('shop', fn ($q) => $q->where('review_requests', true))
            ->orderBy('ends_at')
            ->get();

        $sent = 0;
        foreach ($bookings as $booking) {
            $booking->update(['review_requested_at' => now()]);   // decided either way: never looked at again

            $customer = $booking->customer;
            $askedRecently = Booking::where('customer_id', $customer->id)
                ->whereKeyNot($booking->id)
                ->where('review_requested_at', '>', now()->subDays(self::QUIET_DAYS))
                ->exists();

            if (! $booking->shop->isLive() || ! $customer->wantsFollowUps() || $askedRecently) {
                continue;
            }

            $customer->notify(new ReviewRequest($booking));
            $sent++;
        }

        $this->info("Asked {$sent} client(s) for a review.");

        return self::SUCCESS;
    }
}
