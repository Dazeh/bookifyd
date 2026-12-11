<?php

namespace App\Notifications;

use App\Models\Shop;
use App\Models\User;
use App\Notifications\Concerns\SentInBackground;
use App\Support\MainSite;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the platform's owner admins: someone created an account (App\Support\SignupAlerts). */
class NewSignup extends Notification implements ShouldQueue
{
    use SentInBackground;

    /** @param  string  $kind  business | client | team */
    public function __construct(public User $user, public string $kind, public ?Shop $shop = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = config('app.name');
        $how = match ($this->kind) {
            'business' => 'Signed up to run a business. They go straight on to setting up their shop.',
            'team' => 'Joined the team at '.($this->shop?->name ?? 'a shop').' from an invite.',
            default => $this->shop ? 'Created a client account on '.$this->shop->name.'\'s site.' : 'Created a client account to book appointments.',
        };

        return (new MailMessage)
            ->subject(match ($this->kind) {
                'business' => "New business sign-up on $app: {$this->user->name}",
                'team' => "New team member on $app: {$this->user->name}",
                default => "New client sign-up on $app: {$this->user->name}",
            })
            ->greeting('Someone new signed up')
            ->line('**Name:** '.$this->user->name)
            ->line('**Email:** '.$this->user->email)
            ->line('**How:** '.$how)
            ->line('**When:** '.$this->user->created_at->timezone('Europe/London')->format('j M Y, H:i'))
            ->action('See them in admin', MainSite::route('admin.users.show', $this->user))
            ->line('Choose which sign-ups you hear about in admin → Settings.');
    }
}
