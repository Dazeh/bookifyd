<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\FollowUpFooter;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "It's been 4 weeks: time for your next skin fade?" One tap back to the same service and person. */
class TimeToRebook extends Notification implements ShouldQueueAfterCommit
{
    use FollowUpFooter;
    use SentInBackground;

    public function __construct(public Booking $booking) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking->loadMissing('shop', 'service', 'staff', 'customer');
        $shop = $booking->shop;
        $weeks = (int) round($booking->starts_at->diffInDays(now()) / 7);
        $staff = $booking->staff?->isBookableNow() && $booking->service->is_active ? $booking->staff : null;

        $url = $booking->service->is_active
            ? $shop->serviceUrl($booking->service).($staff ? '?staff='.$staff->id : '')
            : $shop->bookingUrl().'#services';

        $mail = (new MailMessage)
            ->subject("Time for your next {$booking->service->name}?")
            ->greeting('Hi '.$booking->customer->firstName().',')
            ->line("It's been {$weeks} weeks since your {$booking->service->name} at {$shop->name}.".($staff ? " {$staff->name} has times free soon." : ' We have times free soon.'))
            ->action($staff ? "Book with {$staff->name}" : 'Book your next visit', $url)
            ->line('It only takes a minute, and you can pick any day that suits you.');

        return $this->withUnsubscribe($mail, $booking->customer);
    }
}
