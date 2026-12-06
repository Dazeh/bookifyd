<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\DescribesBooking;
use Illuminate\Notifications\Messages\MailMessage;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

class BookingConfirmed extends Notification implements ShouldQueueAfterCommit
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
        $shop = $this->booking->shop;

        $mail = (new MailMessage)
            ->subject("Booking confirmed – {$shop->name}")
            ->greeting('You\'re booked in!')
            ->line("Your appointment at {$shop->name} is confirmed. Here are the details.");

        return $this->bookingLines($mail, $this->booking)
            ->action('View or manage booking', $this->booking->manageUrl())
            ->line(new \Illuminate\Support\HtmlString('Add it to your calendar: <a href="'.e($this->booking->googleCalendarUrl()).'">Google</a> · <a href="'.e($this->booking->calendarFileUrl()).'">Apple, Outlook and others</a>. The invite is attached too.'))
            ->line("Need to cancel? Open the link above and log in (or create an account) with this email address. Please give at least {$shop->cancellation_notice_hours} hours' notice.")
            // Most mail apps offer "Add to calendar" for an attached invite.
            ->attachData(\App\Support\Ics::forBooking($this->booking), 'appointment.ics', ['mime' => 'text/calendar; charset=utf-8; method=PUBLISH']);
    }
}
