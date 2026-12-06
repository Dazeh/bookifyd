<?php

namespace App\Notifications;

use App\Models\Shop;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A reminder to the owner of a shop that isn't live yet, listing what's left to do (shops:nudge). */
class ShopSetupNudge extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;

    public function __construct(public Shop $shop) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = config('app.name');
        $mail = (new MailMessage)
            ->subject("Finish setting up {$this->shop->name}")
            ->greeting("You're nearly there, {$notifiable->name}")
            ->line("{$this->shop->name} isn't taking online bookings yet. Here's what's left:");

        foreach ($this->shop->setupGaps() as $gap) {
            $mail->line('• '.$gap);
        }

        return $mail
            ->action('Finish setting up', route('dashboard'))
            ->line("Stuck on something? Just reply to this email and we'll help.");
    }
}
