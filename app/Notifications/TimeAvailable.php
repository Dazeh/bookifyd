<?php

namespace App\Notifications;

use App\Models\Shop;
use App\Models\Staff;
use App\Notifications\Concerns\FollowUpFooter;
use App\Notifications\Concerns\SentInBackground;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "A time's come up with Jo: Thursday at 2pm." Sent from "Fill a gap" in the calendar (App\Services\GapFiller). */
class TimeAvailable extends Notification implements ShouldQueueAfterCommit
{
    use FollowUpFooter;
    use SentInBackground;

    public function __construct(public Shop $shop, public Staff $staff, public CarbonImmutable $localStart, public ?string $offer = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $shop = $this->shop;
        $when = $this->localStart->setTimezone($shop->timezone);
        $day = $when->isToday() ? 'today' : ($when->isTomorrow() ? 'tomorrow' : $when->format('l j F'));
        $url = $shop->bookingUrl(['staff' => $this->staff->id, 'date' => $when->format('Y-m-d')]).'#services';

        $mail = (new MailMessage)
            ->subject("A time's come up with {$this->staff->name}, {$day} at ".$when->format('H:i'))
            ->greeting('Hi '.$notifiable->firstName().',')
            ->line("{$this->staff->name} at {$shop->name} has a time free {$day} at ".$when->format('H:i').'. It\'s first come, first served.');

        if (filled($this->offer)) {
            $mail->line($this->offer);
        }

        $mail->action('Book it', $url);

        return $this->withUnsubscribe($mail, $notifiable);
    }
}
