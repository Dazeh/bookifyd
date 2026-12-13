<?php

namespace Tests\Feature;

use App\Models\WorkingHour;
use App\Services\AvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

class BookingCalendarTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop(['is_published' => true]);   // open 09:00–17:00 every day; "today" is Tue 5 Jan 2027
    }

    public function test_heat_levels(): void
    {
        $this->assertNull(AvailabilityService::heat(0));
        $this->assertSame('few', AvailabilityService::heat(1));
        $this->assertSame('few', AvailabilityService::heat(3));
        $this->assertSame('some', AvailabilityService::heat(4));
        $this->assertSame('some', AvailabilityService::heat(8));
        $this->assertSame('lots', AvailabilityService::heat(9));
    }

    public function test_each_day_shows_how_busy_it_is(): void
    {
        // Thursday: open for just an hour, so only a few times are left.
        WorkingHour::where('shop_id', $this->shop->id)->where('day_of_week', 4)->update(['starts_at' => '09:00', 'ends_at' => '10:00']);

        $page = Volt::test('public.shop', ['shop' => $this->shop])->call('selectService', $this->haircut->id);
        $days = collect($page->instance()->days)->keyBy('date');

        $this->assertSame('lots', $days['2027-01-06']['heat']);
        $this->assertSame('few', $days['2027-01-07']['heat']);
        $page->assertSee('bg-red-500', false)->assertSee('bg-emerald-500', false)
            ->assertSee('Lots free')->assertSee('Few left')
            ->assertSee('Thursday 7 January, only a few times left', false);
    }

    public function test_the_full_month_calendar(): void
    {
        $page = Volt::test('public.shop', ['shop' => $this->shop])->call('selectService', $this->haircut->id)
            ->assertSee('Month')
            ->call('openMonth')
            ->assertSet('showMonth', true)
            ->assertSee('January 2027');

        $month = $page->instance()->month;
        $this->assertCount(31, $month['days']);
        $this->assertSame(4, $month['blanks']);   // 1 Jan 2027 is a Friday
        $this->assertFalse($month['days'][3]['available']);   // the 4th: already gone
        $this->assertTrue($month['days'][19]['available']);
        $this->assertFalse($month['canBack']);
        $this->assertTrue($month['canForward']);

        // Pick a day: back to the week strip on that week, with the day chosen.
        $page->call('pickDay', '2027-01-20')
            ->assertSet('showMonth', false)
            ->assertSet('date', '2027-01-20')
            ->assertSet('weekOffset', 2);
        $this->assertContains('2027-01-20', array_column($page->instance()->days, 'date'));

        // Not past the booking window (60 days), nor in the past.
        $page->call('openMonth')->call('changeMonth', 1)->call('changeMonth', 1)->assertSee('March 2027');
        $this->assertFalse($page->instance()->month['canForward']);
        $page->call('pickDay', '2027-03-30')->assertNotFound();
        Volt::test('public.shop', ['shop' => $this->shop])->call('selectService', $this->haircut->id)
            ->call('pickDay', '2027-01-04')->assertNotFound();
    }
}
