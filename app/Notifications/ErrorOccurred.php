<?php

namespace App\Notifications;

use App\Models\ErrorReport;
use App\Support\MainSite;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the platform's admins: the app hit an error. Sent at most hourly per error (App\Support\ErrorMonitor). */
class ErrorOccurred extends Notification
{
    public function __construct(public ErrorReport $report) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->report;

        return (new MailMessage)
            ->subject('Error on '.config('app.name').': '.class_basename($r->class))
            ->greeting($r->count > 1 ? "This error has happened {$r->count} times" : 'A new error')
            ->line('**'.class_basename($r->class).':** '.$r->message)
            ->line('**Where:** '.($r->location() ?? 'unknown'))
            ->line('**Last on:** '.$r->url)
            ->line('**First seen:** '.$r->first_seen_at->timezone('Europe/London')->format('j M Y, H:i'))
            ->action('See it in admin', MainSite::route('admin.system').'#errors')
            ->line("You'll hear about this error again in an hour at the earliest, if it keeps happening.");
    }
}
