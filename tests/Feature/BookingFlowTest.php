<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\DepositType;
use App\Exceptions\SlotUnavailableException;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\BookingCancelled;
use App\Notifications\BookingConfirmed;
use App\Notifications\NewBookingForShop;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

class BookingFlowTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop();
        Notification::fake();
    }

    public function test_public_shop_page_lists_services(): void
    {
        $this->get($this->shop->bookingUrl())
            ->assertOk()
            ->assertSee($this->shop->name)
            ->assertSee('Haircut');
    }

    public function test_unpublished_shops_are_hidden_from_the_public(): void
    {
        $this->shop->update(['is_published' => false]);

        $this->get($this->shop->bookingUrl())->assertNotFound();
        $this->actingAs($this->owner)->get($this->shop->bookingUrl())->assertOk()->assertSee('Preview');
    }

    public function test_a_guest_can_book_through_the_wizard(): void
    {
        $component = Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)
            ->assertSet('step', 'time') // single barber: staff step skipped
            ->call('selectDate', '2027-01-06')
            ->call('selectTime', '10:00')
            ->assertSet('step', 'details')
            ->set('name', 'Pat Client')
            ->set('email', 'PAT@example.com')
            ->set('phone', '07700 900000')
            ->call('book')
            ->assertHasNoErrors();

        $booking = Booking::sole();
        $component->assertRedirect(route('booking.show', $booking));

        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame('2027-01-06 10:00:00', $booking->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('pat@example.com', $booking->customer->email);
        $this->assertSame($this->barber->id, $booking->staff_id);

        Notification::assertSentTo($booking->customer, BookingConfirmed::class);
        Notification::assertSentOnDemand(NewBookingForShop::class);

        $this->get(route('booking.show', $booking))->assertOk()->assertSee("You're booked in!", false);
    }

    public function test_double_booking_is_rejected(): void
    {
        $service = app(BookingService::class);
        $when = CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London');

        $service->book($this->shop, $this->haircut, $this->barber, $when, ['name' => 'A', 'email' => 'a@example.com']);

        $this->expectException(SlotUnavailableException::class);
        $service->book($this->shop, $this->haircut, $this->barber, $when->addMinutes(15), ['name' => 'B', 'email' => 'b@example.com']);
    }

    public function test_staff_can_force_a_double_booking_from_the_dashboard(): void
    {
        $service = app(BookingService::class);
        $when = CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London');

        $service->book($this->shop, $this->haircut, $this->barber, $when, ['name' => 'A']);
        $service->book($this->shop, $this->haircut, $this->barber, $when, ['name' => 'Walk-in'], source: 'walk_in', force: true);

        $this->assertSame(2, Booking::count());
    }

    public function test_returning_customers_are_matched_by_email(): void
    {
        $service = app(BookingService::class);
        $service->book($this->shop, $this->haircut, null, CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London'), ['name' => 'Pat', 'email' => 'pat@example.com']);
        $service->book($this->shop, $this->haircut, null, CarbonImmutable::parse('2027-01-06 11:00', 'Europe/London'), ['name' => 'Pat K', 'email' => 'Pat@Example.com', 'phone' => '0123']);

        $this->assertSame(1, $this->shop->customers()->count());
        $this->assertSame('0123', $this->shop->customers()->first()->phone);
    }

    public function test_deposit_puts_the_booking_on_hold_and_sends_to_payment(): void
    {
        config(['services.stripe.secret' => 'sk_test_dummy']);
        $this->shop->forceFill(['stripe_account_id' => 'acct_test', 'stripe_charges_enabled' => true])->save();
        $this->shop->update(['deposit_type' => DepositType::Percent, 'deposit_value' => 25]);

        $component = Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)
            ->call('selectDate', '2027-01-06')
            ->call('selectTime', '10:00')
            ->set('name', 'Pat')->set('email', 'pat@example.com')->set('phone', '0770')
            ->call('book');

        $booking = Booking::sole();
        $component->assertRedirect(route('booking.pay', $booking));

        $this->assertSame(BookingStatus::PendingPayment, $booking->status);
        $this->assertSame(500, $booking->deposit_amount);
        $this->assertNotNull($booking->hold_expires_at);
        Notification::assertNothingSent();

        // Webhook/return confirms it.
        app(BookingService::class)->confirmDeposit($booking, 'pi_123');
        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame(1500, $booking->balanceDue());
        Notification::assertSentTo($booking->customer, BookingConfirmed::class);
    }

    public function test_no_deposit_is_charged_when_stripe_is_not_configured(): void
    {
        config(['services.stripe.secret' => null]);
        $this->shop->update(['deposit_type' => DepositType::Full]);

        $this->assertSame(0, $this->shop->depositFor($this->haircut));
    }

    public function test_no_deposit_is_taken_until_the_shop_connects_its_own_stripe_account(): void
    {
        config(['services.stripe.secret' => 'sk_test_dummy']);
        $this->shop->update(['deposit_type' => DepositType::Full]);

        // Never collected on the platform's account on the shop's behalf.
        $this->assertSame(0, $this->shop->depositFor($this->haircut));
        $booking = app(BookingService::class)->book($this->shop, $this->haircut, null, CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London'), ['name' => 'Pat', 'email' => 'p@example.com']);
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame(0, $booking->deposit_amount);

        $this->actingAs($this->owner)->get(route('dashboard.settings'))->assertSee('Connect Stripe to start taking deposits');

        $this->shop->forceFill(['stripe_account_id' => 'acct_test', 'stripe_charges_enabled' => false])->save();
        $this->assertSame(0, $this->shop->fresh()->depositFor($this->haircut));   // set-up unfinished

        $this->shop->forceFill(['stripe_charges_enabled' => true])->save();
        $this->assertSame(2000, $this->shop->fresh()->depositFor($this->haircut));
    }

    public function test_unpaid_holds_expire(): void
    {
        config(['services.stripe.secret' => 'sk_test_dummy']);
        $this->shop->forceFill(['stripe_account_id' => 'acct_test', 'stripe_charges_enabled' => true])->save();
        $this->shop->update(['deposit_type' => DepositType::Fixed, 'deposit_value' => 500]);

        $booking = app(BookingService::class)->book($this->shop, $this->haircut, null, CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London'), ['name' => 'Pat', 'email' => 'p@example.com']);

        $this->travel(40)->minutes();
        $this->artisan('bookings:expire-holds')->assertSuccessful();

        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        $this->assertSame('system', $booking->fresh()->cancelled_by);
    }

    public function test_customer_can_cancel_within_policy_but_not_after(): void
    {
        $service = app(BookingService::class);
        $soon = $service->book($this->shop, $this->haircut, null, CarbonImmutable::parse('2027-01-05 15:00', 'Europe/London'), ['name' => 'A', 'email' => 'a@example.com']);
        $later = $service->book($this->shop, $this->haircut, null, CarbonImmutable::parse('2027-01-08 15:00', 'Europe/London'), ['name' => 'A', 'email' => 'a@example.com']);

        $this->assertFalse($soon->customerCanCancel()); // 7h away, policy is 24h
        $this->assertTrue($later->customerCanCancel());

        // Not logged in: told to log in, and can't cancel.
        Volt::test('public.booking', ['booking' => $later])
            ->assertSee('log in or create an account')->assertDontSee('Cancel booking')
            ->call('cancel')->assertForbidden();

        // Logged in as someone else: still no.
        $this->actingAs(User::factory()->create(['email' => 'someone@example.com']));
        Volt::test('public.booking', ['booking' => $later])->assertDontSee('Cancel booking')->call('cancel')->assertForbidden();

        // Logged in as the client who booked (opening the link adds it to their account).
        $this->actingAs(User::factory()->create(['email' => 'a@example.com']));
        Volt::test('public.booking', ['booking' => $soon])->call('cancel')->assertForbidden();   // too late
        Volt::test('public.booking', ['booking' => $later])->assertSee('Cancel booking')->call('cancel');

        $this->assertSame(BookingStatus::Cancelled, $later->fresh()->status);
        $this->assertTrue($soon->fresh()->isActive());
        Notification::assertSentTo($later->customer, BookingCancelled::class);
    }

    public function test_reminders_are_sent_once(): void
    {
        $booking = app(BookingService::class)->book($this->shop, $this->haircut, null, CarbonImmutable::parse('2027-01-05 15:00', 'Europe/London'), ['name' => 'A', 'email' => 'a@example.com']);

        $this->artisan('bookings:send-reminders')->expectsOutputToContain('Sent 1');
        $this->artisan('bookings:send-reminders')->expectsOutputToContain('Sent 0');

        $this->assertNotNull($booking->fresh()->reminder_sent_at);
    }
}
