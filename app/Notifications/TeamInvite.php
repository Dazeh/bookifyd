<?php

namespace App\Notifications;

use App\Models\Staff;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To a new team member: join the shop's diary on the platform. */
class TeamInvite extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;

    public function __construct(public Staff $staff) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $staff = $this->staff->loadMissing('shop');
        $shop = $staff->shop;
        $app = config('app.name');

        return (new MailMessage)
            ->subject("Join {$shop->name} on {$app}")
            ->greeting("Hi {$staff->name},")
            ->line("{$shop->name} has added you to their team on {$app}, where they keep their diary and bookings.")
            ->line($staff->isManager()
                ? 'Once you\'re in, you can see and manage the whole diary, clients and settings.'
                : 'Once you\'re in, you can see your appointments and clients, and connect your own calendar.')
            ->action('Set up your login', $staff->inviteUrl())
            ->line('The link works for '.Staff::INVITE_DAYS.' days. If you weren\'t expecting this, you can ignore it.');
    }
}
