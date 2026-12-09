<?php

namespace Tests\Feature;

use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** The calendar's day, week and month views. */
class CalendarViewsTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    public function test_week_and_month_show_everyones_bookings(): void
    {
        Notification::fake();
        $this->createShop();   // Tuesday 5 January 2027
        $sam = \App\Models\Staff::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Sam']);
        $this->haircut->staff()->attach($sam);
        $book = fn (string $at, string $name, $with = null) => app(BookingService::class)->book($this->shop, $this->haircut, $with ?? $this->barber,
            CarbonImmutable::parse($at, 'Europe/London'), ['name' => $name, 'email' => strtolower($name).'@example.com']);
        $book('2027-01-07 10:00', 'Thora');
        $book('2027-01-07 10:15', 'Overlap', $sam);
        $book('2027-01-20 11:00', 'Later');
        $this->actingAs($this->owner);

        $page = Volt::test('dashboard.calendar')->assertSet('view', 'week');   // the default
        $page->set('view', 'week');
        $page->assertSee('4 – 10 January 2027')->assertSee('Thora')->assertSee('Overlap')->assertDontSee('Later');
        $this->assertSame('week', session('calendar_view'), 'The choice is remembered.');

        // Overlapping bookings sit side by side.
        $lanes = collect($page->instance()->weekLayout['2027-01-07'])->map(fn ($i) => [$i['lane'], $i['lanes']])->all();
        $this->assertSame([[0, 2], [1, 2]], $lanes);

        $page->call('go', 'next')->assertSee('11 – 17 January 2027')->assertDontSee('Thora');

        $page->set('view', 'month')->assertSee('January 2027')->assertSee('Later')->assertSee('Thora');
        $this->assertCount(35, $page->instance()->days);   // 28 Dec to 31 Jan

        // Clicking a day opens it.
        $page->call('showDay', '2027-01-20')->assertSet('view', 'day')->assertSet('date', '2027-01-20')->assertSee('Later');

        // A click on an empty time in the week starts a booking that day.
        Volt::test('dashboard.calendar')->set('view', 'week')->call('openNewOn', '2027-01-08', '14:30')
            ->assertSet('date', '2027-01-08')->assertSet('newTime', '14:30')->assertSet('showNew', true);
    }

    public function test_bookings_can_be_dragged_to_another_time_or_person(): void
    {
        Notification::fake();
        $this->createShop();
        $sam = \App\Models\Staff::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Sam']);
        $this->haircut->staff()->attach($sam);
        $book = fn (string $at, string $name, $with = null) => app(BookingService::class)->book($this->shop, $this->haircut, $with ?? $this->barber,
            CarbonImmutable::parse($at, 'Europe/London'), ['name' => $name, 'email' => strtolower($name).'@example.com']);
        $pat = $book('2027-01-07 10:00', 'Pat');
        $book('2027-01-08 11:00', 'Busy');
        $this->actingAs($this->owner);

        $page = Volt::test('dashboard.calendar');

        // To another day and time (week view keeps the same person).
        $page->call('drop', $pat->id, '2027-01-08', 14 * 60 + 30);
        $this->assertSame('2027-01-08 14:30', $pat->fresh()->localStart()->format('Y-m-d H:i'));
        $this->assertSame($this->barber->id, $pat->fresh()->staff_id);

        // Onto someone who's already booked: refused, nothing changes.
        $page->call('drop', $pat->id, '2027-01-08', 11 * 60);
        $this->assertSame('2027-01-08 14:30', $pat->fresh()->localStart()->format('Y-m-d H:i'));

        // Into another team member's column in the day view.
        $page->call('drop', $pat->id, '2027-01-08', 11 * 60, $sam->id);
        $this->assertSame([$sam->id, '11:00'], [$pat->fresh()->staff_id, $pat->fresh()->localStart()->format('H:i')]);

        // Finished bookings stay put.
        $pat->update(['status' => \App\Enums\BookingStatus::Completed]);
        $page->call('drop', $pat->id, '2027-01-09', 9 * 60);
        $this->assertSame('2027-01-08', $pat->fresh()->localStart()->format('Y-m-d'));

        $page->assertSeeHtml('data-drop-col')->assertSeeHtml('data-movable="1"');
    }
}
