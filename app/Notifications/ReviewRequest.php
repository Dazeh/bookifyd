<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\FollowUpFooter;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/** A few hours after an appointment: "How was it?", with the stars right in the email. */
class ReviewRequest extends Notification implements ShouldQueueAfterCommit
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

        // Five big stars, each a link that opens the review page with that rating picked.
        $stars = '';
        foreach (range(1, 5) as $n) {
            $stars .= '<a href="'.e($booking->reviewUrl($n)).'" style="display:inline-block; padding:0 4px; font-size:34px; line-height:40px; color:#f59e0b; text-decoration:none;" title="'.$n.' star'.($n > 1 ? 's' : '').'">&#9733;</a>';
        }

        $mail = (new MailMessage)
            ->subject("How was your visit to {$shop->name}?")
            ->greeting('Hi '.$booking->customer->firstName().',')
            ->line("Thanks for coming in for your {$booking->service->name} with {$booking->staff->name}. How did it go?")
            ->line(new HtmlString('<p style="text-align:center; margin: 8px 0 4px;">'.$stars.'</p><p style="text-align:center; font-size: 13px; color: #71717a; margin-top: 0;">Tap a star to rate. It takes ten seconds.</p>'))
            ->line("Your review helps {$shop->name}, and helps other people find a good ".$shop->staffNoun().'.');

        if ($booking->canBeTipped()) {
            $mail->line(new HtmlString('<p style="text-align:center; font-size: 13px;">Want to thank '.e($booking->staff->name).'? <a href="'.e($booking->manageUrl()).'">Leave a tip</a></p>'));
        }

        return $this->withUnsubscribe($mail, $booking->customer);
    }
}
