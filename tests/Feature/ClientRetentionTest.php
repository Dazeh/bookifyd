<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\DepositType;
use App\Models\Booking;
use App\Models\Review;
use App\Models\WaitlistEntry;
use App\Notifications\BookingCancelled;
use App\Notifications\BookingConfirmed;
use App\Notifications\NewReviewForShop;
use App\Notifications\ReviewRequest;
use App\Notifications\TimeToRebook;
use App\Notifications\WaitlistSlotOpened;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Calendar invites, reviews, "time to book again", waitlists and no-show deposits. */
class ClientRetentionTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop();
        Notification::fake();
    }

    private function book(string $when, string $email = 'pat@example.com', string $name = 'Pat Murphy'): Booking
    {
        return app(BookingService::class)->book($this->shop, $this->haircut, $this->barber,
            CarbonImmutable::parse($when, 'Europe/London'), ['name' => $name, 'email' => $email]);
    }

    /* ------------------------------------------------------------ calendar invites */

    public function test_the_confirmation_carries_a_calendar_invite_and_add_to_calendar_links(): void
    {
        $booking = $this->book('2027-01-06 10:00');

        Notification::assertSentTo($booking->customer, BookingConfirmed::class, function (BookingConfirmed $n) use ($booking) {
            $mail = $n->toMail($booking->customer);
            $ics = $mail->rawAttachments[0]['data'] ?? '';

            return str_contains($ics, 'DTSTART:20270106T100000Z')
                && str_contains($ics, 'UID:'.$booking->uuid.'@')
                && str_contains($ics, 'METHOD:PUBLISH')
                && str_contains(collect($mail->outroLines)->map(fn ($l) => (string) $l)->implode(' '), 'calendar.google.com');
        });

        $this->get($booking->calendarFileUrl())->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertSee('SUMMARY:Haircut at '.$this->shop->name, false);

        // The booking page offers both.
        $this->get($booking->manageUrl())->assertSee('Google Calendar')->assertSee('Apple / Outlook');

        // Cancelling sends a cancellation that takes it out of their calendar.
        app(BookingService::class)->cancel($booking, 'shop');
        Notification::assertSentTo($booking->customer, BookingCancelled::class,
            fn (BookingCancelled $n) => str_contains($n->toMail($booking->customer)->rawAttachments[0]['data'], 'STATUS:CANCELLED'));
    }

    /* ------------------------------------------------------------ reviews */

    public function test_clients_are_asked_for_a_review_a_few_hours_after_their_visit(): void
    {
        $visited = $this->book('2027-01-05 10:00');
        $noShow = $this->book('2027-01-05 11:00', 'nope@example.com');
        $noShow->update(['status' => BookingStatus::NoShow]);

        $this->travelTo(CarbonImmutable::parse('2027-01-05 12:00', 'Europe/London'));
        $this->artisan('bookings:request-reviews');
        Notification::assertNotSentTo($visited->customer, ReviewRequest::class);   // too soon

        $this->travelTo(CarbonImmutable::parse('2027-01-05 14:00', 'Europe/London'));
        $this->artisan('bookings:request-reviews');
        Notification::assertSentTo($visited->customer, ReviewRequest::class,
            fn (ReviewRequest $n) => str_contains(collect($n->toMail($visited->customer)->introLines)->map(fn ($l) => (string) $l)->implode(''), e($visited->reviewUrl(5))));
        Notification::assertNotSentTo($noShow->customer, ReviewRequest::class);

        // Only once.
        $this->artisan('bookings:request-reviews');
        Notification::assertSentToTimes($visited->customer, ReviewRequest::class, 1);
    }

    public function test_a_client_reviews_their_visit_and_it_shows_on_the_website_and_in_search(): void
    {
        $booking = $this->book('2027-01-05 10:00', 'pat@example.com', "Pat O'Brien");
        Volt::test('public.review', ['booking' => $booking])->assertSee("can't be reviewed", false);   // hasn't happened yet

        $this->travelTo(CarbonImmutable::parse('2027-01-06 09:00', 'Europe/London'));
        $this->get($booking->reviewUrl(4))->assertOk()->assertSee('How was your visit?');

        Volt::test('public.review', ['booking' => $booking])
            ->set('rating', 5)->set('comment', 'Best fade in town.')
            ->call('save')->assertHasNoErrors()->assertSee('Thank you!');

        $review = Review::sole();
        $this->assertSame([5, 'Pat O.', $this->barber->id], [$review->rating, $review->reviewer_name, $review->staff_id]);
        Notification::assertSentOnDemand(NewReviewForShop::class);

        // On the shop's website (the Reviews section shows verified reviews by default)...
        $site = $this->shop->site();
        $section = collect($site->sections)->firstWhere('type', 'reviews');
        if ($section) {
            $this->get($this->shop->bookingUrl())->assertSee('Best fade in town.')->assertSee('Verified visit');
        }
        $this->assertSame(['average' => 5.0, 'count' => 1], $this->shop->rating());

        // ...and in Explore, which can sort by rating.
        $this->get(route('explore', ['sort' => 'rating']))->assertOk()->assertSee('5.0')->assertSee('(1)');

        // The owner replies, and can hide it (it still counts).
        $this->actingAs($this->owner);
        Volt::test('dashboard.reviews')->assertSee('Best fade in town.')
            ->call('startReply', $review->id)->set('reply', 'Thanks Pat!')->call('saveReply')
            ->call('toggleHidden', $review->id);
        $this->assertSame('Thanks Pat!', $review->fresh()->reply);
        $this->assertNotNull($review->fresh()->hidden_at);
        $this->assertSame(1, $this->shop->rating()['count']);
    }

    public function test_reviews_are_only_for_visits_that_happened(): void
    {
        $booking = $this->book('2027-01-05 10:00');
        $booking->update(['status' => BookingStatus::NoShow]);
        $this->travelTo(CarbonImmutable::parse('2027-01-06 09:00', 'Europe/London'));

        Volt::test('public.review', ['booking' => $booking])->set('rating', 1)->call('save')->assertForbidden();
        $this->assertSame(0, Review::count());
    }

    /* ------------------------------------------------------------ time to book again */

    public function test_clients_get_a_book_again_email_when_it_is_time(): void
    {
        $this->shop->update(['rebook_reminder_weeks' => 4]);
        $due = $this->book('2027-01-05 10:00');
        $alreadyBack = $this->book('2027-01-05 11:00', 'back@example.com');
        $this->book('2027-01-12 11:00', 'back@example.com');   // booked again since
        $optedOut = $this->book('2027-01-05 12:00', 'quiet@example.com');
        $optedOut->customer->forceFill(['emails_opt_out_at' => now()])->save();

        $this->travelTo(CarbonImmutable::parse('2027-02-02 13:00', 'Europe/London'));
        $this->artisan('bookings:send-rebook-reminders');

        Notification::assertSentTo($due->customer, TimeToRebook::class, function (TimeToRebook $n) use ($due) {
            $mail = $n->toMail($due->customer);

            return $mail->actionUrl === $this->shop->serviceUrl($this->haircut).'?staff='.$this->barber->id
                && str_contains($mail->actionText, 'Jo');
        });
        Notification::assertNotSentTo($alreadyBack->customer, TimeToRebook::class);
        Notification::assertNotSentTo($optedOut->customer, TimeToRebook::class);

        $this->artisan('bookings:send-rebook-reminders');
        Notification::assertSentToTimes($due->customer, TimeToRebook::class, 1);

        // The link opens Jo's times for that service.
        $this->travelTo(CarbonImmutable::parse('2027-02-02 08:00', 'Europe/London'));
        $this->barber->replicate(['calendar_token'])->fill(['name' => 'Sam'])->save();
        $this->haircut->staff()->attach(\App\Models\Staff::where('name', 'Sam')->first());
        $this->shop->update(['allow_staff_selection' => true]);
        $this->get($this->shop->serviceUrl($this->haircut).'?staff='.$this->barber->id)->assertOk()->assertSee('Select a date and time');
    }

    public function test_clients_can_stop_follow_up_emails(): void
    {
        $customer = $this->book('2027-01-05 10:00')->customer;

        $this->get($customer->unsubscribeUrl())->assertOk()->assertSee('Stop these emails');
        $this->post(URL::signedRoute('client.unsubscribe.update', $customer))->assertOk()->assertSee("won't send", false);
        $this->assertFalse($customer->fresh()->wantsFollowUps());

        $this->get(route('client.unsubscribe', $customer))->assertForbidden();   // unsigned
    }

    /* ------------------------------------------------------------ waitlist */

    public function test_clients_join_the_waitlist_for_a_full_day_and_hear_when_a_time_opens(): void
    {
        // Fill Wednesday.
        $bookings = collect();
        for ($t = CarbonImmutable::parse('2027-01-06 09:00', 'Europe/London'); $t->lt(CarbonImmutable::parse('2027-01-06 17:00', 'Europe/London')); $t = $t->addMinutes(30)) {
            $bookings->push($this->book($t->format('Y-m-d H:i'), 'c'.$t->format('Hi').'@example.com'));
        }

        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)
            ->call('selectDate', '2027-01-06')
            ->assertSee('is fully booked')
            ->set('name', 'Alex')->set('email', 'alex@example.com')
            ->call('joinWaitlist')->assertHasNoErrors()->assertSee('on the waitlist');

        $entry = WaitlistEntry::sole();
        $this->assertSame('2027-01-06', $entry->date->format('Y-m-d'));

        // A closed day (Sunday, with no hours) can't be joined.
        \App\Models\WorkingHour::where('day_of_week', 0)->delete();
        Volt::test('public.shop', ['shop' => $this->shop])->call('selectService', $this->haircut->id)
            ->call('selectDate', '2027-01-10')->assertDontSee('is fully booked');

        // A cancellation frees 10:00: Alex hears about it, once.
        app(BookingService::class)->cancel($bookings[2], 'customer');
        Notification::assertSentOnDemand(WaitlistSlotOpened::class, function (WaitlistSlotOpened $n, $channels, AnonymousNotifiable $to) {
            $mail = $n->toMail($to);

            return $to->routes['mail'] === 'alex@example.com' && $n->times === ['10:00']
                && str_ends_with($mail->actionUrl, '?date=2027-01-06&staff='.$this->barber->id);
        });
        $this->assertNotNull($entry->fresh()->notified_at);

        app(BookingService::class)->cancel($bookings[3], 'customer');
        Notification::assertSentOnDemandTimes(WaitlistSlotOpened::class, 1);

        // The link opens that day.
        $this->get($this->shop->serviceUrl($this->haircut).'?date=2027-01-06')->assertOk()->assertSee('10:00');

        // The team see who's waiting on the calendar.
        $this->actingAs($this->owner);
        Volt::test('dashboard.calendar')->set('view', 'day')->set('date', '2027-01-06')->assertSee('waiting for a time')->assertSee('Alex');
    }

    /* ------------------------------------------------------------ no-show deposits */

    public function test_deposits_can_be_just_for_clients_who_have_missed_appointments(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);
        $this->shop->forceFill(['stripe_account_id' => 'acct_1', 'stripe_charges_enabled' => true, 'deposit_type' => DepositType::Fixed, 'deposit_value' => 500, 'deposit_no_show_threshold' => 1])->save();

        $first = $this->book('2027-01-06 10:00', 'new@example.com');
        $this->assertSame(BookingStatus::Confirmed, $first->status);   // a new client books without paying
        $this->assertSame(0, $first->deposit_amount);

        $first->update(['status' => BookingStatus::NoShow]);
        $second = $this->book('2027-01-07 10:00', 'new@example.com');
        $this->assertSame(BookingStatus::PendingPayment, $second->status);
        $this->assertSame(500, $second->deposit_amount);

        // The booking page tells them before they book (once it knows who they are).
        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)->call('selectDate', '2027-01-08')->call('selectTime', '10:00')
            ->set('email', 'someone-else@example.com')->assertSee('Confirm booking')
            ->set('email', 'new@example.com')->assertSee('Continue to pay');

        // And the team are warned.
        $this->actingAs($this->owner);
        $this->get(route('dashboard.customers'))->assertSee('1 no-show');
        $this->get(route('dashboard.customers.show', $first->customer))->assertSee('They pay a deposit when they book online.');

        Volt::test('dashboard.settings')->set('deposit_type', 'fixed')->set('deposit_fixed', '5')->set('deposit_no_show_threshold', 2)->call('saveDeposits')->assertHasNoErrors();
        $this->assertSame(2, $this->shop->fresh()->deposit_no_show_threshold);
    }

    public function test_follow_up_settings_are_saved(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('dashboard.settings'))->assertSee('Client follow-ups')->assertSee('Time to book again', false);

        Volt::test('dashboard.settings')->set('review_requests', false)->set('rebook_reminder_weeks', 6)->set('waitlist_enabled', false)
            ->call('saveFollowUps')->assertHasNoErrors();
        $shop = $this->shop->fresh();
        $this->assertSame([false, 6, false], [$shop->review_requests, $shop->rebook_reminder_weeks, $shop->waitlist_enabled]);

        Volt::test('dashboard.settings')->set('rebook_reminder_weeks', 7)->call('saveFollowUps')->assertHasErrors('rebook_reminder_weeks');
    }
}
