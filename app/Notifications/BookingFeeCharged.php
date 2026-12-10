<?php

namespace App\Notifications;

use App\Models\BookingFee;
use App\Notifications\Concerns\DescribesBooking;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the client a no-show, late cancellation or late arrival fee was charged to their saved card. */
class BookingFeeCharged extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;
    use DescribesBooking;

    public function __construct(public BookingFee $fee) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->fee->booking;
        $shop = $booking->shop;

        $mail = (new MailMessage)
            ->subject("{$this->fee->label()} – {$shop->name}")
            ->greeting("{$shop->name} has charged a {$this->fee->formattedAmount()} ".strtolower($this->fee->label()))
            ->line("This was charged to your {$booking->cardLabel()}, which you saved when you booked, under {$shop->name}'s booking policy.");

        $this->bookingLines($mail, $booking);

        $mail->line('If you think this is a mistake, please contact '.$shop->name.($shop->phone ? ' on '.$shop->phone : ($shop->email ? ' at '.$shop->email : '')).'.');

        return $mail->action('See your booking', $booking->manageUrl());
    }
}
