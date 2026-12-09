<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** The dashboard's quick search. */
class DashboardSearchTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private function book(Customer $customer, Staff $staff, string $when): Booking
    {
        $start = now()->parse($when, 'Europe/London');

        return Booking::forceCreate([
            'shop_id' => $this->shop->id, 'customer_id' => $customer->id, 'staff_id' => $staff->id, 'service_id' => $this->haircut->id,
            'starts_at' => $start->utc(), 'ends_at' => $start->copy()->addMinutes(30)->utc(), 'status' => BookingStatus::Confirmed, 'price' => 2000,
        ]);
    }

    public function test_it_finds_clients_bookings_services_team_and_pages(): void
    {
        $this->createShop();
        $pat = Customer::forceCreate(['shop_id' => $this->shop->id, 'name' => 'Pat Kelly', 'email' => 'pat@example.com', 'phone' => '07700 900123']);
        Customer::forceCreate(['shop_id' => $this->shop->id, 'name' => 'Sam Doyle', 'email' => 'sam@example.com']);
        $booking = $this->book($pat, $this->barber, '2027-01-07 10:00');
        $this->actingAs($this->owner);

        $search = Volt::test('dashboard.search')->set('q', 'kel');
        $results = $search->instance()->results;
        $this->assertSame(['Pat Kelly'], array_column($results['Clients'], 'label'));
        $this->assertSame('Pat Kelly · Haircut', $results['Bookings'][0]['label']);
        $this->assertStringContainsString('booking='.$booking->id, $results['Bookings'][0]['url']);

        $this->assertSame('Pat Kelly', Volt::test('dashboard.search')->set('q', '07700900123')->instance()->results['Clients'][0]['label'], 'Phone numbers match without spaces.');
        $this->assertSame('Pat Kelly · Haircut', Volt::test('dashboard.search')->set('q', $booking->reference)->instance()->results['Bookings'][0]['label']);
        $this->assertSame(['Haircut'], array_column(Volt::test('dashboard.search')->set('q', 'hairc')->instance()->results['Services'], 'label'));
        $this->assertSame(['Jo'], array_column(Volt::test('dashboard.search')->set('q', 'Jo')->instance()->results['Team'], 'label'));
        $this->assertSame(['Opening hours'], array_column(Volt::test('dashboard.search')->set('q', 'holidays')->instance()->results['Pages'], 'label'));
        $this->assertSame([], Volt::test('dashboard.search')->set('q', 'k')->instance()->results);

        // The calendar opens the booking from the link.
        $this->get(route('dashboard.calendar', ['booking' => $booking->id]))->assertOk()->assertSee('Pat Kelly');
    }

    public function test_staff_who_only_see_their_own_clients_only_find_theirs(): void
    {
        $this->createShop();
        $user = User::factory()->create();
        $other = Staff::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Max']);
        $this->barber->update(['user_id' => $user->id, 'role' => 'staff']);
        $this->shop->update(['staff_see_all_bookings' => false]);

        $mine = Customer::forceCreate(['shop_id' => $this->shop->id, 'name' => 'Kelly Mine']);
        $theirs = Customer::forceCreate(['shop_id' => $this->shop->id, 'name' => 'Kelly Theirs']);
        $this->book($mine, $this->barber, '2027-01-07 10:00');
        $this->book($theirs, $other, '2027-01-07 11:00');

        $this->actingAs($user);
        $results = Volt::test('dashboard.search')->set('q', 'kelly')->instance()->results;

        $this->assertSame(['Kelly Mine'], array_column($results['Clients'], 'label'));
        $this->assertCount(1, $results['Bookings']);
        $this->assertArrayNotHasKey('Services', $results);
        $this->assertArrayNotHasKey('Team', $results);
    }
}
