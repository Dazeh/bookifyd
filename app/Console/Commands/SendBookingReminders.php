<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Notifications\BookingReminder;
use App\Support\TextMessages;
use Illuminate\Console\Command;

class SendBookingReminders extends Command
{
    protected $signature = 'bookings:send-reminders {--hours=24 : Send reminders for appointments starting within this many hours}';

    protected $description = 'Email customers a reminder before their appointment (and text them, where the shop has texts)';

    public function handle(): int
    {
        $bookings = Booking::with('customer', 'shop', 'service', 'extras', 'staff')
            ->where('status', BookingStatus::Confirmed)
            ->whereNull('reminder_sent_at')
            ->where('starts_at', '>', now())
            ->where('starts_at', '<=', now()->addHours((int) $this->option('hours')))
            ->get();

        foreach ($bookings as $booking) {
            // BookingReminder picks the email and/or text (see its via()).
            if ($booking->customer->email || TextMessages::shouldText($booking)) {
                $booking->customer->notify(new BookingReminder($booking));
            }

            $booking->update(['reminder_sent_at' => now()]);
        }

        $this->info("Sent {$bookings->count()} reminder(s).");

        return self::SUCCESS;
    }
}
