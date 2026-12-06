<?php

namespace Tests\Feature;

use App\Enums\DepositType;
use App\Models\Booking;
use App\Models\Service;
use App\Models\Staff;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

class AddOnsTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected Service $beard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop();
        Notification::fake();

        $this->beard = Service::factory()->create([
            'shop_id' => $this->shop->id, 'name' => 'Beard trim', 'duration_minutes' => 15, 'price' => 800, 'is_add_on_only' => true,
        ]);
        $this->beard->staff()->attach($this->barber);
        $this->haircut->addOns()->attach($this->beard, ['sort_order' => 0]);
    }

    public function test_clients_can_add_a_suggested_extra_while_booking(): void
    {
        config(['services.stripe.secret' => 'sk_test_dummy']);
        $this->shop->forceFill(['stripe_account_id' => 'acct_test', 'stripe_charges_enabled' => true])->save();
        $this->shop->update(['deposit_type' => DepositType::Percent, 'deposit_value' => 25]);

        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)
            ->assertSet('step', 'extras')
            ->assertSee('Add to your appointment')
            ->assertSee('Beard trim')
            ->call('toggleExtra', $this->beard->id)
            ->assertSee('£28')
            ->call('continueFromExtras')
            ->assertSet('step', 'time')
            ->call('selectDate', '2027-01-06')
            ->call('selectTime', '10:00')
            ->set('name', 'Pat')->set('email', 'pat@example.com')->set('phone', '0770')
            ->call('book')
            ->assertHasNoErrors();

        $booking = Booking::sole();
        $this->assertSame(2800, $booking->price);
        $this->assertSame(700, $booking->deposit_amount);
        $this->assertSame('10:45', $booking->ends_at->format('H:i'));
        $this->assertSame('Haircut + Beard trim', $booking->serviceSummary());
        $this->assertSame(['Beard trim'], $booking->extras->pluck('name')->all());
    }

    public function test_skipping_extras_books_just_the_service(): void
    {
        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)
            ->call('continueFromExtras')
            ->call('selectDate', '2027-01-06')
            ->call('selectTime', '10:00')
            ->set('name', 'Pat')->set('email', 'pat@example.com')->set('phone', '0770')
            ->call('book');

        $booking = Booking::sole();
        $this->assertSame(2000, $booking->price);
        $this->assertSame('10:30', $booking->ends_at->format('H:i'));
        $this->assertCount(0, $booking->extras);
    }

    public function test_the_extra_length_is_used_for_availability(): void
    {
        $slots = app(AvailabilityService::class)->slots($this->shop, $this->haircut, '2027-01-06', extras: [$this->beard]);

        $this->assertArrayHasKey('16:15', $slots);
        $this->assertArrayNotHasKey('16:30', $slots);   // 45 minutes would run past closing
    }

    public function test_add_on_only_services_are_not_on_the_menu(): void
    {
        $this->get($this->shop->bookingUrl())->assertOk()->assertSee('Haircut')->assertDontSee('Beard trim');

        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->beard->id)
            ->assertNotFound();
    }

    public function test_extras_nobody_can_do_alongside_the_service_are_not_offered(): void
    {
        $sam = Staff::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Sam']);
        $this->beard->staff()->sync([$sam->id]);   // Sam does beards but not haircuts

        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)
            ->assertSet('step', 'time');
    }

    public function test_only_staff_who_offer_every_chosen_service_can_be_picked(): void
    {
        $this->shop->update(['allow_staff_selection' => true]);
        $sam = Staff::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Sam']);
        $this->haircut->staff()->attach($sam);   // Sam cuts hair but doesn't do beards

        $component = Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id);
        $this->assertCount(2, $component->instance()->staffOptions);

        $component->call('toggleExtra', $this->beard->id)->call('continueFromExtras')->assertSet('step', 'time');
        $this->assertSame([$this->barber->id], $component->instance()->staffOptions->pluck('id')->all());
    }

    public function test_extras_the_shop_does_not_suggest_are_rejected(): void
    {
        $other = Service::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Colour']);

        $this->expectException(HttpException::class);
        app(BookingService::class)->book($this->shop, $this->haircut, $this->barber,
            CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London'), ['name' => 'Pat'], extras: [$other]);
    }

    public function test_rescheduling_keeps_the_extras_time(): void
    {
        $bookings = app(BookingService::class);
        $booking = $bookings->book($this->shop, $this->haircut, $this->barber,
            CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London'), ['name' => 'Pat'], source: 'dashboard', extras: [$this->beard]);

        $bookings->reschedule($booking, CarbonImmutable::parse('2027-01-06 14:00', 'Europe/London'));

        $this->assertSame('14:45', $booking->fresh()->ends_at->format('H:i'));
    }

    public function test_owners_choose_which_extras_to_suggest(): void
    {
        $this->actingAs($this->owner);
        $wax = Service::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Hot towel']);
        $foreign = Service::factory()->create();   // another shop's service

        Volt::test('dashboard.services')
            ->call('edit', $this->haircut->id)
            ->assertSet('addOnIds', [(string) $this->beard->id])
            ->set('addOnIds', [(string) $wax->id, (string) $this->beard->id, (string) $foreign->id, (string) $this->haircut->id])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([$wax->id, $this->beard->id], $this->haircut->addOns()->pluck('services.id')->all());

        Volt::test('dashboard.services')
            ->call('edit', $wax->id)
            ->set('addOnOnly', true)
            ->call('save');

        $this->assertTrue($wax->fresh()->is_add_on_only);
    }
}
