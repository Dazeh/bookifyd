<?php

namespace App\Notifications;

use App\Models\Referral;
use App\Notifications\Concerns\SentInBackground;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To a shop owner: a business they invited has started paying, so their next month is on us. */
class ReferralRewarded extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;

    public function __construct(public Referral $referral) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $referral = $this->referral->loadMissing('referred', 'referrer');
        $credit = Money::format($referral->credit_amount, $referral->credit_currency ?? 'gbp');

        return (new MailMessage)
            ->subject("Your next month is free: {$referral->referred->name} joined")
            ->greeting('Thanks for spreading the word!')
            ->line("{$referral->referred->name} signed up with your invite link and has just made their first payment.")
            ->line("We've added {$credit} of credit to {$referral->referrer->name}'s account. It comes off your next bill automatically.")
            ->action('Invite another business', \App\Support\MainSite::route('dashboard.referrals'))
            ->line('Every business that joins through your link gets you another month free.');
    }
}
