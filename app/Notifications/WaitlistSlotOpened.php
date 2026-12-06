<?php

namespace App\Notifications;

use App\Models\WaitlistEntry;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A time opened up on a day someone's waiting for. Sent once per waitlist entry. */
class WaitlistSlotOpened extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;

    /** @param  string[]  $times  free start times ("14:30") when it was sent */
    public function __construct(public WaitlistEntry $entry, public array $times = []) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $entry = $this->entry->loadMissing('shop', 'service', 'staff');
        $shop = $entry->shop;
        $day = $entry->date->format('l j F');
        $times = array_slice($this->times, 0, 4);

        $query = array_filter(['date' => $entry->date->format('Y-m-d'), 'staff' => $entry->staff_id]);
        $url = $shop->serviceUrl($entry->service).'?'.http_build_query($query);

        return (new MailMessage)
            ->subject("A time just opened up at {$shop->name}")
            ->greeting('Good news, '.(strtok($entry->name, ' ') ?: $entry->name).'!')
            ->line("A {$entry->service->name} appointment".($entry->staff ? " with {$entry->staff->name}" : '')." is free on {$day}"
                .($times ? ' (from '.implode(', ', $times).(count($this->times) > count($times) ? ' and more' : '').').' : '.'))
            ->action('Book it now', $url)
            ->line('Times go to whoever books first, so don\'t wait too long.')
            ->line("You joined the waitlist for this day, so this is the only email you'll get about it.");
    }
}
