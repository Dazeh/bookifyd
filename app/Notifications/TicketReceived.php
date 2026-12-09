<?php

namespace App\Notifications;

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A new ticket, or a reply on one, for the support inbox. */
class TicketReceived extends Notification implements ShouldQueue
{
    use SentInBackground;

    public function __construct(public SupportTicket $ticket, public SupportTicketMessage $message) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->ticket->loadMissing('user', 'shop');
        $first = $this->ticket->messages()->count() <= 1;

        $mail = (new MailMessage)
            ->subject(($first ? 'New ticket: ' : 'Reply: ').$this->ticket->subject.' ['.$this->ticket->label().']')
            ->greeting($first ? 'New support ticket' : 'They\'ve replied')
            ->line('**From:** '.$this->ticket->user->name.($this->ticket->shop ? ' ('.$this->ticket->shop->name.')' : ''))
            ->line('**About:** '.(SupportTicket::CATEGORIES[$this->ticket->category] ?? $this->ticket->category));

        foreach (preg_split('/\R{2,}/', trim($this->message->body)) as $paragraph) {
            $mail->line($paragraph);
        }

        return $mail->action('Answer in admin', route('admin.tickets.show', $this->ticket));
    }
}
