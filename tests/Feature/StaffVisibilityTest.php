<?php

namespace Tests\Feature;

use App\Models\Staff;
use App\Models\User;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Staff see only their own bookings and clients, unless a manager lets them see the whole team's. */
class StaffVisibilityTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private User $samUser;

    private Staff $sam;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->createShop();

        // Jo (from createShop) has Pat booked; Sam, staff with a login, has Alex.
        $this->samUser = User::factory()->create();
        $this->sam = Staff::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Sam', 'user_id' => $this->samUser->id, 'role' => 'staff']);
        $this->haircut->staff()->attach($this->sam);

        $book = fn (Staff $with, string $name, string $time) => app(BookingService::class)->book($this->shop, $this->haircut, $with,
            CarbonImmutable::parse("2027-01-05 $time", 'Europe/London'), ['name' => $name, 'email' => strtolower(explode(' ', $name)[0]).'@example.com']);
        $book($this->barber, 'Pat Murphy', '10:00');
        $book($this->sam, 'Alex Byrne', '11:00');
    }

    public function test_staff_only_see_their_own_by_default(): void
    {
        $this->assertFalse($this->shop->fresh()->staff_see_all_bookings);
        $this->actingAs($this->samUser);

        $this->get(route('dashboard'))->assertSee('Alex Byrne')->assertDontSee('Pat Murphy');
        Volt::test('dashboard.calendar')->set('date', '2027-01-05')->assertSee('Alex Byrne')->assertDontSee('Pat Murphy');
        $this->get(route('dashboard.bookings'))->assertSee('Alex Byrne')->assertDontSee('Pat Murphy')->assertDontSee('Whole team');
        $this->get(route('dashboard.customers'))->assertSee('Alex Byrne')->assertDontSee('Pat Murphy')->assertDontSee('Add client');

        $pat = $this->shop->customers()->where('name', 'Pat Murphy')->sole();
        $alex = $this->shop->customers()->where('name', 'Alex Byrne')->sole();
        $this->get(route('dashboard.customers.show', $pat))->assertNotFound();
        $this->get(route('dashboard.customers.show', $alex))->assertOk();

        // Nor can they open, find or book over someone else's.
        $patBooking = $pat->bookings()->sole();
        Volt::test('dashboard.calendar')->call('select', $patBooking->id)->assertNotFound();
        Volt::test('dashboard.calendar')->set('customerSearch', 'Pat')->assertDontSee('pat@example.com');
        Volt::test('dashboard.calendar')->call('chooseCustomer', $pat->id)->assertNotFound();
        Volt::test('dashboard.overview')->call('mark', $patBooking->id, 'completed')->assertForbidden();
    }

    public function test_a_manager_can_let_staff_see_everything(): void
    {
        $this->actingAs($this->owner);
        Volt::test('dashboard.staff')->assertSee("Staff can see the whole team's bookings", false)->set('staffSeeAll', true);
        $this->assertTrue($this->shop->fresh()->staff_see_all_bookings);

        $this->actingAs($this->samUser);
        $this->get(route('dashboard'))->assertSee('Alex Byrne')->assertSee('Pat Murphy');
        Volt::test('dashboard.calendar')->set('date', '2027-01-05')->assertSee('Pat Murphy');
        $this->get(route('dashboard.bookings'))->assertSee('Pat Murphy');
        $this->get(route('dashboard.customers.show', $this->shop->customers()->where('name', 'Pat Murphy')->sole()))->assertOk();

        // Only owners and managers can change it.
        $this->get(route('dashboard.staff'))->assertForbidden();
    }

    public function test_managers_always_see_everything(): void
    {
        $this->sam->update(['role' => 'manager']);
        $this->actingAs($this->samUser);

        $this->get(route('dashboard.bookings'))->assertSee('Pat Murphy')->assertSee('Alex Byrne');
        $this->get(route('dashboard.customers'))->assertSee('Pat Murphy');
    }
}
