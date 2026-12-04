<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Staff;
use App\Models\TimeOff;
use App\Models\WorkingHour;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

class AvailabilityTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private const WEDNESDAY = '2027-01-06';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop();
    }

    private function times(string $date = self::WEDNESDAY, ?Staff $staff = null): array
    {
        return array_keys(app(AvailabilityService::class)->slots($this->shop, $this->haircut->fresh(), $date, $staff));
    }

    private function book(string $start, int $minutes = 30, int $buffer = 0, BookingStatus $status = BookingStatus::Confirmed, ?Staff $staff = null): Booking
    {
        $customer = new Customer(['name' => 'Test']);
        $customer->shop_id = $this->shop->id;
        $customer->save();

        $s = CarbonImmutable::parse($start, 'Europe/London')->utc();

        return Booking::create([
            'shop_id' => $this->shop->id, 'customer_id' => $customer->id, 'staff_id' => ($staff ?? $this->barber)->id,
            'service_id' => $this->haircut->id, 'starts_at' => $s, 'ends_at' => $s->addMinutes($minutes),
            'buffer_minutes' => $buffer, 'status' => $status, 'price' => 2000,
            'hold_expires_at' => $status === BookingStatus::PendingPayment ? now()->addMinutes(30) : null,
        ]);
    }

    public function test_slots_cover_opening_hours_at_the_shop_interval(): void
    {
        $times = $this->times();

        $this->assertSame('09:00', $times[0]);
        $this->assertSame('16:30', end($times)); // last 30-min slot that ends by 17:00
        $this->assertCount(31, $times);          // 09:00..16:30 every 15 min
    }

    public function test_shops_can_offer_a_start_time_every_45_minutes(): void
    {
        $this->actingAs($this->owner);
        \Livewire\Volt\Volt::test('dashboard.settings')->set('slot_interval', 45)->call('saveRules')->assertHasNoErrors();
        $this->assertSame(45, $this->shop->fresh()->slot_interval);

        $this->shop->refresh();
        $times = $this->times();
        $this->assertSame(['09:00', '09:45', '10:30', '11:15'], array_slice($times, 0, 4));
        $this->assertSame('16:30', end($times));   // 09:00 + 10 × 45 min, and a 30-min cut still ends by 17:00
        $this->assertCount(11, $times);

        \Livewire\Volt\Volt::test('dashboard.settings')->set('slot_interval', 7)->call('saveRules')->assertHasErrors('slot_interval');
    }

    public function test_existing_bookings_and_their_buffer_block_time(): void
    {
        $this->book(self::WEDNESDAY.' 10:00', 30, buffer: 15); // blocks 10:00–10:45

        $times = $this->times();

        $this->assertContains('09:30', $times);    // 09:30–10:00 fits exactly
        $this->assertNotContains('09:45', $times); // would overlap 10:00
        $this->assertNotContains('10:30', $times); // inside buffer
        $this->assertContains('10:45', $times);
    }

    public function test_cancelled_bookings_and_expired_holds_free_the_slot(): void
    {
        $this->book(self::WEDNESDAY.' 10:00', status: BookingStatus::Cancelled);
        $hold = $this->book(self::WEDNESDAY.' 11:00', status: BookingStatus::PendingPayment);

        $this->assertContains('10:00', $this->times());
        $this->assertNotContains('11:00', $this->times());

        $hold->update(['hold_expires_at' => now()->subMinute()]);
        $this->assertContains('11:00', $this->times());
    }

    public function test_time_off_and_shop_closures_remove_slots(): void
    {
        TimeOff::create(['shop_id' => $this->shop->id, 'staff_id' => $this->barber->id,
            'starts_at' => CarbonImmutable::parse(self::WEDNESDAY.' 12:00', 'Europe/London')->utc(),
            'ends_at' => CarbonImmutable::parse(self::WEDNESDAY.' 13:00', 'Europe/London')->utc()]);

        $times = $this->times();
        $this->assertNotContains('12:00', $times);
        $this->assertNotContains('11:45', $times);
        $this->assertContains('13:00', $times);

        // Whole-shop closure the next day.
        TimeOff::create(['shop_id' => $this->shop->id, 'staff_id' => null,
            'starts_at' => CarbonImmutable::parse('2027-01-07', 'Europe/London')->utc(),
            'ends_at' => CarbonImmutable::parse('2027-01-08', 'Europe/London')->utc()]);

        $this->assertSame([], $this->times('2027-01-07'));
    }

    public function test_staff_own_hours_override_shop_hours(): void
    {
        WorkingHour::create(['shop_id' => $this->shop->id, 'staff_id' => $this->barber->id, 'day_of_week' => 3, 'starts_at' => '12:00', 'ends_at' => '14:00']);

        $times = $this->times();
        $this->assertSame('12:00', $times[0]);
        $this->assertSame('13:30', end($times));

        // They have custom hours but none on Thursday, so they are off.
        $this->assertSame([], $this->times('2027-01-07'));
    }

    public function test_minimum_notice_and_booking_horizon(): void
    {
        $this->shop->update(['min_notice_minutes' => 120, 'max_advance_days' => 7]);

        $today = $this->times('2027-01-05'); // now is 08:00
        $this->assertSame('10:00', $today[0]);

        $this->assertSame([], $this->times('2027-01-04'));  // past
        $this->assertNotSame([], $this->times('2027-01-12')); // +7 days
        $this->assertSame([], $this->times('2027-01-13'));  // beyond horizon
    }

    public function test_any_staff_combines_availability_and_skips_people_who_do_not_offer_the_service(): void
    {
        $second = Staff::factory()->create(['shop_id' => $this->shop->id]);
        $this->haircut->staff()->attach($second);
        $nonCutter = Staff::factory()->create(['shop_id' => $this->shop->id]);

        $this->book(self::WEDNESDAY.' 10:00');

        $slots = app(AvailabilityService::class)->slots($this->shop, $this->haircut, self::WEDNESDAY);

        $this->assertSame([$second->id], $slots['10:00']);
        $this->assertEqualsCanonicalizing([$this->barber->id, $second->id], $slots['11:00']);
        $this->assertNotContains($nonCutter->id, $slots['11:00']);
    }
}
