<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\DescribesBooking;
use Illuminate\Notifications\Messages\MailMessage;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

class BookingCancelled extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;
    use DescribesBooking;

    public function __construct(public Booking $booking, public bool $forShop = false) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $shop = $this->booking->shop;

        if ($this->forShop) {
            $mail = (new MailMessage)
                ->subject("Cancelled: {$this->booking->customer->name}, ".$this->booking->localStart()->format('D j M H:i'))
                ->greeting('A client cancelled their booking');

            return $this->bookingLines($mail, $this->booking);
        }

        $mail = (new MailMessage)
            ->subject("Booking cancelled – {$shop->name}")
            ->greeting('Your booking has been cancelled');

        $this->bookingLines($mail, $this->booking);

        if ($this->booking->cancellation_reason) {
            $mail->line('Reason: '.$this->booking->cancellation_reason);
        }

        if ($this->booking->deposit_paid_at) {
            $mail->line('Any deposit you paid will be refunded to your card within 5–10 working days.');
        }

        return $mail->action('Book again', $shop->bookingUrl())
            // Takes it out of their calendar, if they added the invite.
            ->attachData(\App\Support\Ics::forBooking($this->booking, cancelled: true), 'cancelled.ics', ['mime' => 'text/calendar; charset=utf-8; method=CANCEL']);
    }
}
