<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\DescribesBooking;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingReminder extends Notification
{
    use DescribesBooking;

    public function __construct(public Booking $booking) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Reminder: your appointment at '.$this->booking->shop->name)
            ->greeting('See you soon!');

        return $this->bookingLines($mail, $this->booking)
            ->action('View or manage booking', $this->booking->manageUrl());
    }
}
