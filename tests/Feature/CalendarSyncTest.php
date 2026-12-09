<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\CalendarBusyTime;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\CalendarSync;
use App\Support\IcsReader;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Team members' own calendars blocking online booking, their bookings feed, and the dashboard as a phone app. */
class CalendarSyncTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop();
        Notification::fake();
    }

    private const CALENDAR = <<<'ICS'
BEGIN:VCALENDAR
VERSION:2.0
X-WR-TIMEZONE:Europe/London
BEGIN:VEVENT
UID:dentist@example
DTSTART;TZID=Europe/London:20270106T100000
DTEND;TZID=Europe/London:20270106T110000
SUMMARY:Dentist
BEGIN:VALARM
TRIGGER:-PT15M
ACTION:DISPLAY
END:VALARM
END:VEVENT
BEGIN:VEVENT
UID:birthday@example
DTSTART;VALUE=DATE:20270106
DTEND;VALUE=DATE:20270107
TRANSP:TRANSPARENT
SUMMARY:Mum's birthday
END:VEVENT
BEGIN:VEVENT
UID:cancelled@example
DTSTART:20270106T140000Z
DTEND:20270106T150000Z
STATUS:CANCELLED
END:VEVENT
BEGIN:VEVENT
UID:school-run@example
DTSTART;TZID=Europe/London:20261201T150000
DTEND;TZID=Europe/London:20261201T153000
RRULE:FREQ=WEEKLY;BYDAY=TU,TH;UNTIL=20271231T000000Z
EXDATE;TZID=Europe/London:20270107T150000
SUMMARY:School run
END:VEVENT
BEGIN:VEVENT
UID:school-run@example
RECURRENCE-ID;TZID=Europe/London:20270112T150000
DTSTART;TZID=Europe/London:20270112T160000
DTEND;TZID=Europe/London:20270112T163000
SUMMARY:School run (late)
END:VEVENT
BEGIN:VEVENT
UID:standup@example
DTSTART:20200106T090000Z
DTEND:20200106T091500Z
RRULE:FREQ=DAILY
SUMMARY:Very long-running daily
END:VEVENT
BEGIN:VEVENT
UID:abc@bookings.bookifyd
DTSTART:20270106T120000Z
DTEND:20270106T123000Z
SUMMARY:One of our own bookings, read back
END:VEVENT
END:VCALENDAR
ICS;

    public function test_the_reader_finds_busy_times_and_skips_free_cancelled_and_our_own(): void
    {
        $busy = collect(IcsReader::busyTimes(self::CALENDAR, CarbonImmutable::parse('2027-01-05 00:00'), CarbonImmutable::parse('2027-01-14 00:00'), 'Europe/London'))
            ->map(fn ($b) => $b[0]->format('D d H:i').'-'.$b[1]->format('H:i'))
            ->reject(fn ($s) => str_ends_with($s, '09:00-09:15'))   // the daily one, checked below
            ->sort()->values()->all();

        $this->assertSame([
            'Tue 05 15:00-15:30',   // school run, Tuesdays and Thursdays...
            'Tue 12 16:00-16:30',   // ...moved later this week
            'Wed 06 10:00-11:00',   // dentist (its reminder alarm is ignored)
            // Thu 7th: skipped (EXDATE). Birthday: marked free. Cancelled: ignored. Our own booking: ignored.
        ], $busy);

        // A daily event that started years ago still reaches today.
        $daily = collect(IcsReader::busyTimes(self::CALENDAR, CarbonImmutable::parse('2027-01-05 00:00'), CarbonImmutable::parse('2027-01-08 00:00'), 'UTC'))
            ->filter(fn ($b) => $b[0]->format('H:i') === '09:00');
        $this->assertCount(3, $daily);
    }

    public function test_monthly_and_clock_change_repeats(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:x\r\nDTSTART;TZID=Europe/London:20270301T090000\r\nDTEND;TZID=Europe/London:20270301T100000\r\nRRULE:FREQ=MONTHLY;BYDAY=-1FR;COUNT=3\r\nEND:VEVENT\r\nEND:VCALENDAR";

        $busy = IcsReader::busyTimes($ics, CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-12-31'), 'UTC');

        // Last Friday of March, April, May at 9am London: 9:00 UTC before the clocks change, 8:00 UTC after.
        $this->assertSame(['2027-03-26 09:00', '2027-04-30 08:00', '2027-05-28 08:00'], array_map(fn ($b) => $b[0]->format('Y-m-d H:i'), $busy));
    }

    public function test_a_connected_calendar_blocks_online_booking(): void
    {
        Http::fake(['calendar.example.com/*' => Http::response(self::CALENDAR)]);
        $this->barber->forceFill(['calendar_feed_url' => 'https://calendar.example.com/private.ics'])->save();

        $this->mockPublicDns();   // the test's made-up host, treated as a public address

        $found = app(CalendarSync::class)->sync($this->barber->fresh());
        $this->assertGreaterThan(3, $found);
        $this->assertNull($this->barber->fresh()->calendar_sync_error);

        $slots = app(AvailabilityService::class)->slots($this->shop, $this->haircut, '2027-01-06');
        $this->assertArrayNotHasKey('10:00', $slots);
        $this->assertArrayNotHasKey('10:30', $slots);
        $this->assertArrayHasKey('11:00', $slots);
        $this->assertArrayHasKey('09:30', $slots);

        // The team see it in the calendar.
        $this->actingAs($this->owner);
        Volt::test('dashboard.calendar')->set('view', 'day')->set('date', '2027-01-06')->assertSee('Busy (own calendar)');
    }

    public function test_addresses_inside_the_server_network_are_refused(): void
    {
        Http::fake();

        foreach (['https://127.0.0.1/cal.ics', 'https://10.0.0.5/cal.ics', 'https://localhost/cal.ics', 'http://calendar.example.com/x.ics', 'https://user:pw@calendar.example.com/x.ics'] as $url) {
            $this->barber->forceFill(['calendar_feed_url' => $url])->save();
            app(CalendarSync::class)->sync($this->barber->fresh());
            $this->assertNotNull($this->barber->fresh()->calendar_sync_error, $url);
        }

        Http::assertNothingSent();
    }

    public function test_staff_connect_their_calendar_and_subscribe_to_their_bookings(): void
    {
        $this->actingAs($this->owner);

        Volt::test('dashboard.staff-calendar', ['staffId' => $this->barber->id])
            ->assertSee('Block busy times')
            ->set('feedUrl', 'ftp://nope')->call('connect')->assertHasErrors('feedUrl');

        $this->get(route('dashboard.staff.edit', $this->barber))->assertOk()->assertSee('Calendar sync');

        // Their bookings, as a feed for their own calendar app.
        $booking = app(BookingService::class)->book($this->shop, $this->haircut, $this->barber,
            CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London'), ['name' => 'Pat Murphy', 'email' => 'pat@example.com', 'phone' => '07700900123']);
        $feed = $this->barber->fresh()->bookingsFeedUrl();

        auth()->logout();
        $this->get($feed)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertSee('SUMMARY:Pat Murphy – Haircut', false)->assertSee('07700900123')->assertDontSee('2000');

        $booking->update(['status' => BookingStatus::Cancelled]);
        $this->get($feed)->assertDontSee('Pat Murphy');

        $this->get(route('calendar.feed', str_repeat('a', 40)))->assertNotFound();

        // Staff can do their own, from their profile.
        $staffUser = \App\Models\User::factory()->create();
        $this->barber->update(['user_id' => $staffUser->id]);
        $this->actingAs($staffUser);
        $this->get(route('settings.profile'))->assertSee('Your calendar');
    }

    public function test_the_dashboard_installs_as_an_app_with_a_today_view(): void
    {
        $this->get(route('manifest'))->assertOk()->assertJsonPath('display', 'standalone')->assertJsonPath('icons.0.src', '/icons/icon-192.png');
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('icons/icon-512.png'));

        $booking = app(BookingService::class)->book($this->shop, $this->haircut, $this->barber,
            CarbonImmutable::parse('2027-01-05 09:00', 'Europe/London'), ['name' => 'Pat Murphy', 'email' => 'pat@example.com']);

        $this->actingAs($this->owner);
        $this->get(route('dashboard'))->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSeeInOrder(['Today', 'Pat Murphy', 'Up next', 'Done']);

        $this->travelTo(CarbonImmutable::parse('2027-01-05 09:20', 'Europe/London'));
        Volt::test('dashboard.overview')->call('mark', $booking->id, 'no_show')->assertSee('1 no-show before');
        $this->assertSame(BookingStatus::NoShow, $booking->fresh()->status);

        Volt::test('dashboard.overview')->call('mark', $booking->id, 'confirmed');
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);

        // Only someone at this shop, and staff only for their own bookings.
        $other = \App\Models\Staff::factory()->create(['shop_id' => $this->shop->id, 'user_id' => \App\Models\User::factory()->create()->id]);
        $this->actingAs($other->user);
        Volt::test('dashboard.overview')->call('mark', $booking->id, 'completed')->assertForbidden();
    }

    /** Make calendar.example.com resolve to a public address for the SSRF check. */
    private function mockPublicDns(): void
    {
        $this->app->bind(CalendarSync::class, fn () => new class extends CalendarSync {
            protected function resolve(string $host): array
            {
                return $host === 'calendar.example.com' ? ['93.184.216.34'] : parent::resolve($host);
            }
        });
    }
}
