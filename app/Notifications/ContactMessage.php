<?php

namespace App\Notifications;

use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A message from the contact page, to the platform's support inbox. Replying goes straight to the sender. */
class ContactMessage extends Notification implements ShouldQueue
{
    use SentInBackground;

    public const TOPICS = [
        'business' => 'I run a business (or want to)',
        'booking' => 'A booking I made',
        'account' => 'My account or login',
        'other' => 'Something else',
    ];

    public function __construct(public string $name, public string $email, public string $topic, public string $body) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Contact: '.(self::TOPICS[$this->topic] ?? 'Message').' – '.$this->name)
            ->replyTo($this->email, $this->name)
            ->greeting('New message from the contact page')
            ->line("**From:** {$this->name} ({$this->email})")
            ->line('**About:** '.(self::TOPICS[$this->topic] ?? $this->topic));

        foreach (preg_split('/\R{2,}/', trim($this->body)) as $paragraph) {
            $mail->line($paragraph);   // the mail template escapes it
        }

        return $mail->line('Reply to this email to answer them.');
    }
}
