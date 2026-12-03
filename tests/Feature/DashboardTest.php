<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Shop;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_users_without_a_shop_are_sent_to_get_started(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertRedirect(route('get-started'));
        $this->get(route('get-started'))->assertOk();
        $this->get(route('my-bookings'))->assertOk();
        $this->get(route('shop.create'))->assertOk();
    }

    public function test_owner_can_view_every_dashboard_page(): void
    {
        $this->createShop();
        $this->actingAs($this->owner);
        $customer = $this->shop->customers()->forceCreate(['shop_id' => $this->shop->id, 'name' => 'Pat']);

        foreach ([
            route('dashboard'),
            route('dashboard.calendar'),
            route('dashboard.calendar', ['date' => '2027-01-06']),
            route('dashboard.bookings'),
            route('dashboard.customers'),
            route('dashboard.customers.show', $customer),
            route('dashboard.services'),
            route('dashboard.staff'),
            route('dashboard.staff.edit', $this->barber),
            route('dashboard.hours'),
            route('dashboard.settings'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_staff_cannot_manage_settings(): void
    {
        $this->createShop();
        $user = User::factory()->create();
        Staff::factory()->create(['shop_id' => $this->shop->id, 'user_id' => $user->id, 'role' => 'staff']);

        $this->actingAs($user);
        $this->get(route('dashboard.calendar'))->assertOk();
        $this->get(route('dashboard.settings'))->assertForbidden();
        $this->get(route('dashboard.services'))->assertForbidden();
    }

    public function test_shops_cannot_see_each_others_data(): void
    {
        $this->createShop();
        $other = Shop::factory()->create();
        $theirCustomer = Customer::forceCreate(['shop_id' => $other->id, 'name' => 'Not yours']);
        $theirStaff = Staff::factory()->create(['shop_id' => $other->id]);

        $this->actingAs($this->owner);
        $this->get(route('dashboard.customers.show', $theirCustomer))->assertNotFound();
        $this->get(route('dashboard.staff.edit', $theirStaff))->assertNotFound();

        // Switching to a shop you don't belong to is refused.
        $this->post(route('shop.switch', $other->id))->assertForbidden();
    }

    public function test_creating_a_shop_sets_up_hours_team_and_services(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('onboarding.create-shop')
            ->set('name', 'Fresh Cuts')
            ->set('template', 'barber')
            ->call('create')
            ->assertRedirect(route('dashboard'));

        $shop = Shop::where('owner_id', $user->id)->sole();
        $this->assertSame('fresh-cuts', $shop->slug);
        $this->assertFalse($shop->is_published);
        $this->assertSame(6, $shop->openingHours()->count());
        $this->assertSame(1, $shop->staff()->count());
        $this->assertGreaterThan(0, $shop->services()->count());
        $this->assertSame($shop->services()->count(), $shop->staff()->first()->services()->count());
    }

    public function test_owner_can_add_a_booking_from_the_calendar(): void
    {
        $this->createShop();
        $this->actingAs($this->owner);

        Volt::test('dashboard.calendar')
            ->set('date', '2027-01-06')
            ->call('openNew', $this->barber->id, '10:00')
            ->set('newServiceId', $this->haircut->id)
            ->set('newName', 'Phone booking')
            ->call('createBooking')
            ->assertHasNoErrors()
            ->assertSet('showNew', false);

        $this->assertSame('dashboard', $this->shop->bookings()->sole()->source);
    }

    public function test_opening_hours_can_be_edited(): void
    {
        $this->createShop();
        $this->actingAs($this->owner);

        Volt::test('dashboard.hours-editor')
            ->set('days.0.open', false)
            ->set('days.1.ranges', [['start' => '09:00', 'end' => '12:00'], ['start' => '13:00', 'end' => '18:00']])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(0, $this->shop->openingHours()->where('day_of_week', 0)->count());
        $this->assertSame(2, $this->shop->openingHours()->where('day_of_week', 1)->count());

        Volt::test('dashboard.hours-editor')
            ->set('days.2.ranges', [['start' => '12:00', 'end' => '10:00']])
            ->call('save')
            ->assertHasErrors('days.2');
    }
}
