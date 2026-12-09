<?php

namespace App\Notifications;

use App\Models\Shop;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A message from the enquiry form on a shop's website, to the shop. Replying goes straight to the sender. */
class ShopEnquiry extends Notification implements ShouldQueue
{
    use SentInBackground;

    public function __construct(
        public Shop $shop,
        public string $name,
        public string $email,
        public ?string $phone,
        public ?string $date,
        public string $body,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("New enquiry from {$this->name}")
            ->replyTo($this->email, $this->name)
            ->greeting('New enquiry from your website')
            ->line("**From:** {$this->name} ({$this->email})");

        if ($this->phone) {
            $mail->line("**Phone:** {$this->phone}");
        }
        if ($this->date) {
            $mail->line('**Date:** '.\Illuminate\Support\Carbon::parse($this->date)->format('l j F Y'));
        }
        foreach (preg_split('/\R{2,}/', trim($this->body)) as $paragraph) {
            $mail->line($paragraph);   // the mail template escapes it
        }

        return $mail->line('Reply to this email to answer them.');
    }
}
