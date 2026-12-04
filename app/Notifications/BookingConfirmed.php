<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\DescribesBooking;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingConfirmed extends Notification
{
    use DescribesBooking;

    public function __construct(public Booking $booking) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $shop = $this->booking->shop;

        $mail = (new MailMessage)
            ->subject("Booking confirmed – {$shop->name}")
            ->greeting('You\'re booked in!');

        return $this->bookingLines($mail, $this->booking)
            ->action('View or manage booking', $this->booking->manageUrl())
            ->line("Need to cancel? Open the link above and log in (or create an account) with this email address. Please give at least {$shop->cancellation_notice_hours} hours' notice.");
    }
}
