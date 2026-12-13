<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\DescribesBooking;
use App\Notifications\Concerns\SentInBackground;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A client moved their own booking: the new time for them (with a fresh calendar invite), and a heads-up for the shop. */
class BookingMoved extends Notification implements ShouldQueueAfterCommit
{
    use DescribesBooking;
    use SentInBackground;

    public function __construct(public Booking $booking, public CarbonInterface $was, public bool $forShop = false) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking->loadMissing('shop', 'customer');
        $was = $this->was->copy()->setTimezone($booking->shop->timezone)->format('D j M, H:i');

        if ($this->forShop) {
            $mail = (new MailMessage)
                ->subject("Moved: {$booking->customer->name}, now ".$booking->localStart()->format('D j M H:i'))
                ->greeting('A client moved their booking')
                ->line("It was {$was}.");

            return $this->bookingLines($mail, $booking, ['Client' => $booking->customer->name]);
        }

        $mail = (new MailMessage)
            ->subject("Booking moved – {$booking->shop->name}")
            ->greeting('Your booking has moved')
            ->line("It was {$was}. Here's the new time:");

        return $this->bookingLines($mail, $booking)
            ->action('View your booking', $booking->manageUrl())
            ->attachData(\App\Support\Ics::forBooking($booking), 'booking.ics', ['mime' => 'text/calendar; charset=utf-8; method=REQUEST']);
    }
}
