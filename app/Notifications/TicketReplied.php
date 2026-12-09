<?php

namespace App\Notifications;

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** We've answered someone's ticket: the email. (The line under the bell is saved straight away: see SupportTicket::addMessage.) */
class TicketReplied extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;

    public function __construct(public SupportTicket $ticket, public SupportTicketMessage $message) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Re: {$this->ticket->subject} [{$this->ticket->label()}]")
            ->greeting('We\'ve replied to your ticket')
            ->line("**{$this->ticket->subject}**");

        foreach (preg_split('/\R{2,}/', trim($this->message->body)) as $paragraph) {
            $mail->line($paragraph);
        }

        return $mail->action('View and reply', route('dashboard.support.show', $this->ticket))
            ->line('Please reply from your dashboard rather than to this email, so it stays with the ticket.');
    }
}
