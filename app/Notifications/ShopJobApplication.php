<?php

namespace App\Notifications;

use App\Models\Shop;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An application from the "We're hiring" section of a shop's website, to the shop. Replying goes to the applicant. */
class ShopJobApplication extends Notification implements ShouldQueue
{
    use SentInBackground;

    public function __construct(
        public Shop $shop,
        public string $name,
        public string $email,
        public ?string $phone,
        public ?string $role,
        public ?string $portfolio,
        public string $body,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Job application from '.$this->name.($this->role ? " ({$this->role})" : ''))
            ->replyTo($this->email, $this->name)
            ->greeting('New job application from your website')
            ->line("**From:** {$this->name} ({$this->email})");

        if ($this->phone) {
            $mail->line("**Phone:** {$this->phone}");
        }
        if ($this->role) {
            $mail->line("**For:** {$this->role}");
        }
        if ($this->portfolio) {
            $mail->line("**Their work:** {$this->portfolio}");
        }
        foreach (preg_split('/\R{2,}/', trim($this->body)) as $paragraph) {
            $mail->line($paragraph);   // the mail template escapes it
        }

        return $mail->line('Reply to this email to answer them.');
    }
}
