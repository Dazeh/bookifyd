<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Shop;
use App\Notifications\TimeToRebook;
use Illuminate\Console\Command;

/**
 * "Time for your next visit?" Sent the chosen number of weeks after a client's last appointment
 * at a shop that has these switched on, unless they've already booked again.
 */
class SendRebookReminders extends Command
{
    protected $signature = 'bookings:send-rebook-reminders';

    protected $description = 'Email clients when it\'s time to book their next appointment';

    public function handle(): int
    {
        $sent = 0;

        Shop::where('rebook_reminder_weeks', '>', 0)->each(function (Shop $shop) use (&$sent) {
            if (! $shop->isLive()) {
                return;
            }

            $due = now()->subWeeks($shop->rebook_reminder_weeks);

            // Their last visit was around then (a week's leeway, in case this didn't run one day).
            $bookings = Booking::with('customer', 'service', 'staff')
                ->where('shop_id', $shop->id)
                ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed])
                ->whereNull('rebook_sent_at')
                ->whereBetween('starts_at', [$due->copy()->subWeek(), $due])
                ->orderByDesc('starts_at')
                ->get()
                ->unique('customer_id');

            foreach ($bookings as $booking) {
                $customer = $booking->customer;

                // Booked since (or still to come), or cancelled since: they don't need nudging.
                $bookedAgain = Booking::where('customer_id', $customer->id)
                    ->whereKeyNot($booking->id)
                    ->where('starts_at', '>', $booking->starts_at)
                    ->where('status', '!=', BookingStatus::Cancelled)
                    ->exists();

                Booking::where('customer_id', $customer->id)->whereNull('rebook_sent_at')
                    ->where('starts_at', '<=', $booking->starts_at)->update(['rebook_sent_at' => now()]);

                if ($bookedAgain || ! $customer->wantsFollowUps()) {
                    continue;
                }

                $customer->notify(new TimeToRebook($booking));
                $sent++;
            }
        });

        $this->info("Sent {$sent} rebooking reminder(s).");

        return self::SUCCESS;
    }
}
