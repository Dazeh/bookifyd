<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\DescribesBooking;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewBookingForShop extends Notification
{
    use DescribesBooking;

    public function __construct(public Booking $booking) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $customer = $this->booking->customer;

        $mail = (new MailMessage)
            ->subject("New booking: {$customer->name}, ".$this->booking->localStart()->format('D j M H:i'))
            ->greeting('New online booking')
            ->line("Client: {$customer->name}".($customer->phone ? " · {$customer->phone}" : ''));

        if ($this->booking->customer_notes) {
            $mail->line('Notes: '.$this->booking->customer_notes);
        }

        return $this->bookingLines($mail, $this->booking)
            ->action('Open calendar', route('dashboard.calendar', ['date' => $this->booking->localStart()->format('Y-m-d')]));
    }
}
