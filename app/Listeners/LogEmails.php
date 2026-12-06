<?php

namespace App\Listeners;

use App\Models\Booking;
use App\Models\EmailLog;
use App\Models\Shop;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobFailed;

/** Keeps the email log (admin → Emails): every email sent, and every one that gave up retrying. */
class LogEmails
{
    public function sent(NotificationSent $event): void
    {
        if ($event->channel !== 'mail') {
            return;
        }

        $message = $event->response?->getOriginalMessage();
        $to = $message ? collect($message->getTo())->map->getAddress()->implode(', ') : null;

        $this->record($event->notifiable, $event->notification, 'sent', $message?->getSubject(), $to);
    }

    public function failed(JobFailed $event): void
    {
        $command = $event->job->payload()['data']['command'] ?? null;
        if (! is_string($command) || ! str_contains($command, SendQueuedNotifications::class)) {
            return;
        }

        rescue(function () use ($command, $event) {
            $job = unserialize($command);
            if (! $job instanceof SendQueuedNotifications || ($job->channels && ! in_array('mail', $job->channels, true))) {
                return;
            }

            foreach ($job->notifiables as $notifiable) {
                $subject = rescue(fn () => $job->notification->toMail($notifiable)->subject, report: false);
                $this->record($notifiable, $job->notification, 'failed', $subject, null, $event->exception->getMessage());
            }
        }, report: true);
    }

    private function record(object $notifiable, object $notification, string $status, ?string $subject, ?string $to, ?string $error = null): void
    {
        rescue(function () use ($notifiable, $notification, $status, $subject, $to, $error) {
            $anonymous = $notifiable instanceof AnonymousNotifiable;
            $to ??= $this->addressOf($notifiable, $notification);

            $booking = ($notification->booking ?? null) instanceof Booking ? $notification->booking : null;
            $shop = ($notification->shop ?? null) instanceof Shop ? $notification->shop : $booking?->shop;

            EmailLog::create([
                'notifiable_type' => $anonymous ? null : $notifiable::class,
                'notifiable_id' => $anonymous ? null : $notifiable->getKey(),
                'to' => mb_substr((string) $to, 0, 255),
                'shop_id' => $shop?->id,
                'booking_id' => $booking?->id,
                'notification' => $notification::class,
                'subject' => $subject ? mb_substr($subject, 0, 255) : null,
                'status' => $status,
                'error' => $error ? mb_substr($error, 0, 2000) : null,
                // Our own emails can be sent again. Laravel's password and verification emails can't:
                // they hold one-time links (and a reset token shouldn't sit in a table).
                'payload' => str_starts_with($notification::class, 'App\\Notifications\\') ? serialize($notification) : null,
            ]);
        }, report: true);
    }

    private function addressOf(object $notifiable, object $notification): string
    {
        $route = $notifiable instanceof AnonymousNotifiable
            ? ($notifiable->routes['mail'] ?? '')
            : $notifiable->routeNotificationFor('mail', $notification);

        if (is_array($route)) {
            $first = array_key_first($route);
            $route = is_string($first) ? $first : ($route[$first] ?? '');
        }

        return (string) $route;
    }
}
