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

    public function test_the_stripe_step_is_only_ticked_once_stripe_is_connected(): void
    {
        $this->createShop(['is_published' => false, 'stripe_charges_enabled' => false]);
        $this->actingAs($this->owner);

        // A fresh shop without deposits: Stripe isn't connected, so it isn't ticked, just marked optional.
        $this->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['Get ready to take bookings', 'href="'.route('dashboard.settings').'#payments"', 'Connect Stripe to take deposits', 'optional'], false);

        // Optional steps don't keep the checklist open once everything else is done.
        $this->shop->update(['is_published' => true]);
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Get ready to take bookings');

        $this->shop->forceFill(['is_published' => false, 'stripe_charges_enabled' => true])->save();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Connect Stripe to take deposits</a>', false);
    }

    public function test_copy_booking_link_button_copies_the_shops_link(): void
    {
        $this->createShop();

        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('Copy booking link')
            ->assertSee('x-on:click="copy('.e(\Illuminate\Support\Js::from($this->shop->bookingUrl())).')"', false)
            ->assertSee('document.execCommand', false);   // works on plain http too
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

    public function test_nail_salons_get_a_nail_menu_and_a_matching_website(): void
    {
        $user = User::factory()->create(['name' => 'Nia Lee']);
        $this->actingAs($user);

        Volt::test('onboarding.create-shop')
            ->assertSee('Nail salon')
            ->set('name', 'Polished Nails')
            ->set('business_type', 'nail_salon')
            ->assertSet('template', 'nail_salon')   // menu suggested from the type
            ->call('create')
            ->assertHasNoErrors();

        $shop = Shop::where('owner_id', $user->id)->sole();
        $this->assertSame('nail_salon', $shop->business_type);
        $this->assertSame(['Extensions & art', 'Manicures', 'Pedicures'], $shop->serviceCategories()->pluck('name')->sort()->values()->all());
        $this->assertTrue($shop->services()->where('name', 'Gel manicure')->exists());
        $this->assertSame('Nail technician', $shop->staff()->first()->title);

        // Their website starts on the pink Blush design, and talks about nail technicians.
        $this->assertSame('blush', $shop->site()->template);
        $shop->update(['is_published' => true]);
        $service = $shop->services()->first();
        Volt::test('public.shop', ['shop' => $shop])->call('selectService', $service->id)
            ->set('step', 'details')->assertSee('Notes for your nail technician');

        // And clients can find them.
        $this->get(route('explore', ['type' => 'nail_salon']))->assertSee('Polished Nails');
    }

    public function test_types_added_later_get_a_matching_starter_menu(): void
    {
        \App\Models\BusinessType::create(['key' => 'personal_trainer', 'name' => 'Personal Trainer', 'plural' => 'Personal Trainers', 'staff_noun' => 'trainer', 'sort_order' => 9]);
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('onboarding.create-shop')
            ->assertSee('Personal Trainer')
            ->set('business_type', 'personal_trainer')
            ->assertSet('template', 'fitness')
            ->set('step', 5)->assertSee('Adds you to the team as a trainer')->set('step', 1)
            ->set('business_type', 'beauty')->assertSet('template', 'beauty')
            ->set('business_type', 'unisex')->assertSet('template', 'hair_salon')
            ->set('business_type', 'personal_trainer')
            ->set('name', 'Peak PT')
            ->call('create')->assertHasNoErrors();

        $shop = Shop::where('owner_id', $user->id)->sole();
        $this->assertTrue($shop->services()->where('name', '1:1 session')->exists());
        $this->assertSame(0, $shop->services()->where('name', 'Free consultation')->value('price'));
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

    public function test_the_calendar_still_shows_bookings_with_someone_who_was_switched_off(): void
    {
        $this->createShop();
        $this->actingAs($this->owner);
        $booking = app(\App\Services\BookingService::class)->book($this->shop, $this->haircut, $this->barber,
            \Carbon\CarbonImmutable::parse('2027-01-06 14:00', 'Europe/London'), ['name' => 'Dessie Client', 'email' => 'dessie@example.com']);
        $this->barber->update(['is_active' => false]);

        Volt::test('dashboard.calendar', ['date' => '2027-01-06'])->set('view', 'day')
            ->set('date', '2027-01-06')
            ->assertSee('Dessie Client')
            ->assertSee('Not active')
            ->assertDontSeeHtml('aria-label="Book Jo at');

        // Moving it: they can't keep it, so the form starts with someone on the team, preferring the same name.
        $sam = \App\Models\Staff::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Sam']);
        $jo = \App\Models\Staff::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Jo']);   // a duplicate
        foreach ([$sam, $jo] as $member) {
            $member->services()->attach($this->haircut);
        }
        Volt::test('dashboard.calendar')->set('view', 'day')->set('date', '2027-01-06')
            ->call('select', $booking->id)->assertSet('rsStaffId', $jo->id)
            ->set('rsStaffId', $this->barber->id)->call('reschedule')->assertHasErrors('rsStaffId')
            ->set('rsStaffId', $jo->id)->call('reschedule')->assertHasNoErrors();
        $this->assertSame($jo->id, $booking->fresh()->staff_id);

        // A day with nothing for them: no column.
        Volt::test('dashboard.calendar')->set('view', 'day')->set('date', '2027-01-07')->assertDontSee('Not active');
    }
}
