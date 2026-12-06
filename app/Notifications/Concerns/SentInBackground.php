<?php

namespace App\Notifications\Concerns;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\Middleware\RateLimited;

/**
 * Emails are sent from the queue, never during the page request: a slow or refusing mail
 * provider can't break a booking. A refused send (e.g. the provider's per-second limit) is
 * retried with growing gaps for up to an hour. MAIL_MAX_PER_SECOND spaces sends out.
 *
 * Use with "implements ShouldQueueAfterCommit", so nothing is sent for a booking that wasn't saved.
 */
trait SentInBackground
{
    use Queueable;

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHour();
    }

    /** Seconds to wait before each retry after a failed send. */
    public function backoff(): array
    {
        return [10, 30, 120, 600];
    }

    public function middleware(object $notifiable, string $channel): array
    {
        return $channel === 'mail' && config('mail.max_per_second') ? [new RateLimited('emails')] : [];
    }
}
