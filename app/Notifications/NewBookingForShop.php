<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\DescribesBooking;
use Illuminate\Notifications\Messages\MailMessage;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

class NewBookingForShop extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;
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
            ->line("{$customer->name} has booked online.");

        return $this->bookingLines($mail, $this->booking, [
            'Client' => $customer->name,
            'Phone' => $customer->phone,
            'Email' => $customer->email,
            'Notes' => $this->booking->customer_notes,
            'Photos' => ($n = count($this->booking->photos ?? [])) ? $n.' '.\Illuminate\Support\Str::plural('photo', $n).' added: see the booking in your calendar' : null,
        ])
            ->action('Open calendar', route('dashboard.calendar', ['date' => $this->booking->localStart()->format('Y-m-d')]));
    }
}
