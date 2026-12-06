<?php

namespace App\Notifications;

use App\Models\Broadcast;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** An email from admin → Emails to shop owners, with a way to unsubscribe. */
class PlatformUpdate extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;

    public function __construct(public Broadcast $broadcast) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $unsubscribe = URL::signedRoute('email.unsubscribe', ['user' => $notifiable->id]);

        // The admin writes Markdown; any HTML they type is shown as text.
        $body = new HtmlString(Str::markdown($this->broadcast->body, ['html_input' => 'escape', 'allow_unsafe_links' => false]));

        return (new MailMessage)
            ->subject($this->broadcast->subject)
            ->greeting("Hello {$notifiable->name},")
            ->line($body)
            ->line(new HtmlString('<p class="sub" style="font-size: 12px; color: #71717a;">You get these emails because you run a business on '.e(config('app.name')).'. <a href="'.e($unsubscribe).'">Unsubscribe from updates</a>. Booking and billing emails still come.</p>'))
            ->withSymfonyMessage(fn ($message) => $message->getHeaders()->addTextHeader('List-Unsubscribe', "<$unsubscribe>"));
    }
}
