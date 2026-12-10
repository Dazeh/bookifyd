<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** The bookings list: when each was made, and sorting by any column. */
class BookingsListTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->createShop();

        $book = fn (string $name, string $time, string $madeAt, int $price) => tap(app(BookingService::class)->book($this->shop, $this->haircut, $this->barber,
            CarbonImmutable::parse("2027-01-06 $time", 'Europe/London'), ['name' => $name, 'email' => strtolower($name).'@example.com']),
            fn (Booking $b) => $b->forceFill(['created_at' => CarbonImmutable::parse($madeAt, 'Europe/London'), 'price' => $price])->save());

        $book('Cara', '09:00', '2027-01-04 18:30', 2500);   // soonest, booked last
        $book('Abby', '10:00', '2026-12-20 09:15', 1500);   // booked first, cheapest
        $book('Beth', '11:00', '2027-01-02 12:00', 3000);
    }

    private function order($component): array
    {
        preg_match_all('/>(Abby|Beth|Cara)</', $component->html(), $matches);

        return $matches[1];
    }

    public function test_it_shows_when_each_booking_was_made(): void
    {
        $this->actingAs($this->owner);

        Volt::test('dashboard.bookings')
            ->assertSee('Booked')
            ->assertSee('4 Jan, 18:30')
            ->assertSee('20 Dec 2026, 09:15');   // another year shows the year
    }

    public function test_upcoming_is_soonest_first_until_a_column_is_picked(): void
    {
        $this->actingAs($this->owner);
        $list = Volt::test('dashboard.bookings');
        $this->assertSame(['Cara', 'Abby', 'Beth'], $this->order($list));

        // Booked: newest first, then flips.
        $list->call('sortBy', 'created_at')->assertSet('sort', 'created_at')->assertSet('direction', 'desc');
        $this->assertSame(['Cara', 'Beth', 'Abby'], $this->order($list));
        $list->call('sortBy', 'created_at')->assertSet('direction', 'asc');
        $this->assertSame(['Abby', 'Beth', 'Cara'], $this->order($list));

        $list->call('sortBy', 'client');
        $this->assertSame(['Abby', 'Beth', 'Cara'], $this->order($list));

        $list->call('sortBy', 'price');   // highest first
        $this->assertSame(['Beth', 'Cara', 'Abby'], $this->order($list));

        $list->call('sortBy', 'starts_at')->call('sortBy', 'starts_at');   // latest first
        $this->assertSame(['Beth', 'Abby', 'Cara'], $this->order($list));

        // Anything else is ignored.
        $list->call('sortBy', 'password')->assertSet('sort', 'starts_at');
    }

    public function test_the_sort_is_kept_in_the_address(): void
    {
        $this->actingAs($this->owner);

        $this->get(route('dashboard.bookings', ['sort' => 'created_at', 'direction' => 'desc']))->assertOk()
            ->assertSeeInOrder(['Cara', 'Beth', 'Abby']);
        $this->get(route('dashboard.bookings', ['sort' => 'nonsense']))->assertOk()
            ->assertSeeInOrder(['Cara', 'Abby', 'Beth']);
    }
}
