<?php

namespace App\Notifications;

use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To someone an admin made an account for: a link to choose their password. */
class AccountCreated extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;

    public function __construct(public string $token, public ?string $shopName = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = config('app.name');
        $minutes = config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject("Your {$app} account is ready")
            ->greeting("Hi {$notifiable->name},")
            ->line($this->shopName
                ? "We've set up {$this->shopName} on {$app} for you. Choose a password to log in and take a look."
                : "We've made you an account on {$app}. Choose a password to log in.")
            ->action('Choose your password', route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]))
            ->line("The link works for {$minutes} minutes. After that, use \"Forgot your password?\" on the login page with this email address.");
    }
}
