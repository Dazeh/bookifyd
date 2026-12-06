<?php

namespace Tests\Feature;

use App\Notifications\BookingConfirmed;
use App\Notifications\NewBookingForShop;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Emails go out from the queue, so a mail provider problem can't break a booking. */
class EmailQueueTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    public function test_booking_emails_are_queued_not_sent_during_the_request(): void
    {
        $this->createShop();
        Queue::fake();

        app(BookingService::class)->book($this->shop, $this->haircut, $this->barber,
            CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London'), ['name' => 'Pat', 'email' => 'pat@example.com'], source: 'online');

        Queue::assertPushed(SendQueuedNotifications::class, fn ($job) => $job->notification instanceof BookingConfirmed);
        Queue::assertPushed(SendQueuedNotifications::class, fn ($job) => $job->notification instanceof NewBookingForShop);

        // Refused sends (e.g. "too many emails per second") are retried for up to an hour, with gaps.
        $job = Queue::pushed(SendQueuedNotifications::class)->first();
        $this->assertTrue($job->retryUntil()->greaterThan(now()->addMinutes(55)));
        $this->assertSame([10, 30, 120, 600], $job->backoff());
    }

    public function test_emails_can_be_spaced_out_for_providers_with_a_limit(): void
    {
        $this->createShop();
        $booking = app(BookingService::class)->book($this->shop, $this->haircut, $this->barber,
            CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London'), ['name' => 'Pat', 'email' => 'pat@example.com']);
        $email = new BookingConfirmed($booking);

        config(['mail.max_per_second' => null]);   // whatever .env says
        $this->assertSame([], $email->middleware($this->owner, 'mail'));
        config(['mail.max_per_second' => 1]);
        $this->assertInstanceOf(\Illuminate\Queue\Middleware\RateLimited::class, $email->middleware($this->owner, 'mail')[0]);
    }
}
