<?php

namespace App\Notifications;

use App\Models\PriceChange;
use App\Models\Shop;
use Illuminate\Notifications\Messages\MailMessage;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/** Tells a shop owner their subscription price is changing, ahead of the change. */
class SubscriptionPriceChanging extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;
    /** @param  int  $current  @param  int  $new  their monthly total now and after, at their current team size (minor units) */
    public function __construct(public Shop $shop, public PriceChange $change, public int $current, public int $new) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = config('app.name');
        $money = fn (int $minor) => $this->change->money($minor);
        $immediate = ! $this->change->effective_at || $this->change->effective_at->isPast();
        $from = $immediate ? 'from your next payment' : 'from your first payment on or after '.$this->change->effective_at->format('j F Y');
        $up = $this->new > $this->current;

        $mail = (new MailMessage)
            ->subject(($up ? 'Your' : 'Good news: your')." $app price is changing")
            ->greeting("Hello {$notifiable->name},")
            ->line("We're changing the price of $app for {$this->shop->name}, $from.")
            ->line('**Monthly plan:** '.$money($this->change->base_amount).' (includes '.config('billing.included_barbers').' '.str('team member')->plural(config('billing.included_barbers')).')')
            ->line('**Each extra team member:** '.$money($this->change->extra_amount).' a month');

        if ($this->current !== $this->new) {
            $mail->line('With your current team, that takes your monthly bill from '.$money($this->current).' to **'.$money($this->new).'**.');
        }

        if ($up) {
            $mail->line("You don't need to do anything. If you'd rather not continue, you can cancel any time before then from your Billing page.");
        }

        return $mail
            ->action('View your billing', route('dashboard.billing'))
            ->line("Thanks for using $app.");
    }
}
