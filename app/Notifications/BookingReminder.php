<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\Concerns\DescribesBooking;
use App\Notifications\Concerns\SentInBackground;
use App\Notifications\Messages\TextMessage;
use App\Services\Sms;
use App\Support\TextMessages;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The day-before reminder: an email, plus a text where the shop has text reminders (App\Support\TextMessages). */
class BookingReminder extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;
    use DescribesBooking;

    /** Resending from the email log sends only the email again, not another text. */
    public bool $emailOnly = false;

    public function __construct(public Booking $booking) {}

    public function via(object $notifiable): array
    {
        return array_values(array_filter([
            filled($notifiable->routeNotificationFor('mail', $this)) ? 'mail' : null,
            ! $this->emailOnly && TextMessages::shouldText($this->booking) ? SmsChannel::class : null,
        ]));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Reminder: your appointment at '.$this->booking->shop->name)
            ->greeting('See you soon!')
            ->line('Just a reminder of your upcoming appointment at '.$this->booking->shop->name.'.');

        return $this->bookingLines($mail, $this->booking)
            ->action('View or manage booking', $this->booking->manageUrl());
    }

    /** Kept to one text (160 characters) where it can be: plain characters, no link. */
    public function toSms(object $notifiable): ?TextMessage
    {
        $booking = $this->booking;
        $shop = $booking->shop;
        $to = Sms::mobileNumber($booking->customer?->phone, $shop->country ?? 'GB');
        if (! $to) {
            return null;
        }

        $when = $booking->starts_at->setTimezone($shop->timezone)->format('D j M \a\t g:ia');
        $what = \Illuminate\Support\Str::ascii($booking->service->name);
        $where = \Illuminate\Support\Str::ascii($shop->name);

        $body = "Reminder: {$what} at {$where}, {$when}.";
        $change = $shop->phone ? " Can't make it? Call {$shop->phone}." : (filled($booking->customer?->email) ? " Can't make it? See your booking email." : '');

        return new TextMessage($to, Sms::segments($body.$change) === 1 ? $body.$change : $body, $shop, $booking);
    }
}
