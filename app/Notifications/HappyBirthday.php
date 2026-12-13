<?php

namespace App\Notifications;

use App\Models\Shop;
use App\Notifications\Concerns\FollowUpFooter;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Happy birthday from Sharp Fade", with the shop's treat if it has one. */
class HappyBirthday extends Notification implements ShouldQueueAfterCommit
{
    use FollowUpFooter;
    use SentInBackground;

    public function __construct(public Shop $shop) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Happy birthday from {$this->shop->name}!")
            ->greeting('Happy birthday, '.$notifiable->firstName().'!')
            ->line("Everyone at {$this->shop->name} hopes you have a great day.");

        if (filled($this->shop->birthday_offer)) {
            $mail->line('As a treat: '.$this->shop->birthday_offer);
        }

        $mail->action('Book a visit', $this->shop->bookingUrl().'#services');

        return $this->withUnsubscribe($mail, $notifiable);
    }
}
