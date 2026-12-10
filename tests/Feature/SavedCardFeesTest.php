<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\DepositType;
use App\Models\Booking;
use App\Models\BookingFee;
use App\Models\User;
use App\Notifications\BookingFeeCharged;
use App\Services\BookingFees;
use App\Services\BookingService;
use App\Services\StripeService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Stripe\Checkout\Session as CheckoutSession;
use Stripe\Exception\CardException;
use Stripe\PaymentIntent;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** "Save card only": clients save a card when they book; the shop can charge a no-show or late fee later. */
class SavedCardFeesTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private const CARD = ['customer' => 'cus_1', 'payment_method' => 'pm_1', 'brand' => 'visa', 'last4' => '4242'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.secret' => 'sk_test_dummy', 'services.stripe.webhook_secret' => 'whsec_test', 'booking.platform_fee_percent' => 0]);
        $this->createShop();
        $this->shop->forceFill([
            'stripe_account_id' => 'acct_test', 'stripe_charges_enabled' => true,
            'deposit_type' => DepositType::Card, 'cancellation_notice_hours' => 24,
            'no_show_fee_type' => 'fixed', 'no_show_fee_value' => 1500,
            'late_cancel_fee_type' => 'percent', 'late_cancel_fee_value' => 50,
            'late_arrival_fee_type' => 'fixed', 'late_arrival_fee_value' => 0,   // off
        ])->save();
        Notification::fake();
    }

    /** A booking on Wed 6 Jan 2027 with a card saved. */
    private function bookingWithCard(string $time = '10:00'): Booking
    {
        $booking = app(BookingService::class)->book($this->shop, $this->haircut, $this->barber, CarbonImmutable::parse("2027-01-06 $time", 'Europe/London'),
            ['name' => 'Aoife', 'email' => 'aoife@example.com', 'phone' => '07700900123']);
        app(BookingService::class)->confirmCard($booking, self::CARD);

        return $booking->fresh();
    }

    public function test_clients_save_a_card_to_book_and_nothing_is_taken(): void
    {
        $this->partialMock(StripeService::class, function ($mock) {
            $mock->shouldReceive('createCardCheckout')->once()->andReturnUsing(function (Booking $booking) {
                $booking->update(['stripe_checkout_session_id' => 'cs_setup_1']);

                return CheckoutSession::constructFrom(['id' => 'cs_setup_1', 'url' => 'https://checkout.stripe.test/cs_setup_1']);
            });
            $mock->shouldReceive('savedCard')->with(\Mockery::type(Booking::class), 'cs_setup_1')->andReturn(self::CARD);
            $mock->shouldNotReceive('createDepositCheckout');
        });

        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)->call('selectDate', '2027-01-06')->call('selectTime', '10:00')
            ->assertSee('Nothing is taken now')
            ->assertSee("£15 if you don't turn up")
            ->assertSee('50% of the price if you cancel with less than 1 day notice')
            ->assertDontSee('if you arrive late')   // that fee is off
            ->assertSee('Continue to save your card')
            ->set('name', 'Aoife')->set('email', 'aoife@example.com')->set('phone', '07700900123')
            ->call('book');

        $booking = Booking::sole();
        $this->assertTrue($booking->card_required);
        $this->assertSame(0, $booking->deposit_amount);
        $this->assertSame(BookingStatus::PendingPayment, $booking->status);   // held until the card is saved

        $this->get(route('booking.pay', $booking))->assertRedirect('https://checkout.stripe.test/cs_setup_1');

        // Back from Stripe: the card is looked up, then the booking is confirmed.
        $this->get(route('booking.paid', $booking).'?session_id=cs_setup_1')->assertRedirect($booking->manageUrl());
        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame('Visa ending 4242', $booking->cardLabel());
        $this->assertNull($booking->hold_expires_at);
        $this->assertNull($booking->deposit_paid_at);

        $this->get($booking->manageUrl())->assertOk()->assertSee('Card saved')->assertSee('Visa ending 4242');
    }

    public function test_the_webhook_confirms_a_saved_card_and_an_abandoned_one_frees_the_slot(): void
    {
        $this->partialMock(StripeService::class)->shouldReceive('savedCard')->andReturn(self::CARD);
        $book = fn (string $time) => app(BookingService::class)->book($this->shop, $this->haircut, $this->barber, CarbonImmutable::parse("2027-01-06 $time", 'Europe/London'),
            ['name' => 'Aoife', 'email' => 'aoife@example.com', 'phone' => '07700900123']);

        $saved = $book('10:00');
        $saved->update(['stripe_checkout_session_id' => 'cs_a']);
        $this->webhook('checkout.session.completed', ['id' => 'cs_a', 'object' => 'checkout.session', 'mode' => 'setup', 'payment_status' => 'no_payment_required', 'metadata' => ['booking_id' => $saved->id]])->assertOk();
        $this->assertSame(BookingStatus::Confirmed, $saved->fresh()->status);
        $this->assertSame('pm_1', $saved->fresh()->stripe_payment_method_id);

        $abandoned = $book('11:00');
        $abandoned->update(['stripe_checkout_session_id' => 'cs_b']);
        $this->webhook('checkout.session.expired', ['id' => 'cs_b', 'object' => 'checkout.session', 'mode' => 'setup', 'metadata' => ['booking_id' => $abandoned->id]])->assertOk();
        $this->assertSame(BookingStatus::Cancelled, $abandoned->fresh()->status);
        $this->assertSame('Card not added in time', $abandoned->fresh()->cancellation_reason);
    }

    public function test_bookings_made_by_the_shop_do_not_need_a_card(): void
    {
        $booking = app(BookingService::class)->book($this->shop, $this->haircut, $this->barber, CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London'),
            ['name' => 'Aoife', 'phone' => '07700900123'], source: 'dashboard');

        $this->assertFalse($booking->card_required);
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
    }

    public function test_the_shop_charges_a_no_show_fee_once_and_can_refund_it(): void
    {
        $booking = $this->bookingWithCard();
        $this->partialMock(StripeService::class, function ($mock) {
            $mock->shouldReceive('chargeSavedCard')->once()->withArgs(fn ($b, $amount) => $amount === 1500)
                ->andReturn(PaymentIntent::constructFrom(['id' => 'pi_fee', 'status' => 'succeeded']));
            $mock->shouldReceive('refundPayment')->once()->withArgs(fn ($shop, $pi) => $pi === 'pi_fee');
        });
        $this->actingAs($this->owner);

        // Nothing to charge while the booking's still on.
        $page = Volt::test('dashboard.calendar')->call('select', $booking->id)->assertDontSee('Charge £15');

        $page->call('setStatus', 'no_show')
            ->assertSee('Visa ending 4242')
            ->assertSee('Charge £15 no-show fee')
            ->call('chargeFee', 'no_show')
            ->assertDontSee('Charge £15 no-show fee');   // can't be charged twice

        $fee = BookingFee::sole();
        $this->assertSame(['no_show', 1500, 'succeeded', 'pi_fee', $this->owner->id], [$fee->type, $fee->amount, $fee->status, $fee->stripe_payment_intent_id, $fee->user_id]);
        Notification::assertSentTo($booking->customer, BookingFeeCharged::class, fn ($n) => str_contains($n->toMail($booking->customer)->render(), 'Visa ending 4242'));

        try {
            app(BookingFees::class)->charge($booking->fresh(), 'no_show', $this->owner);
            $this->fail('A fee was charged twice.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertSame(1, BookingFee::count());

        $page->call('refundFee', $fee->id);
        $this->assertSame('refunded', $fee->fresh()->status);

        $this->get($booking->manageUrl())->assertSee('No-show fee')->assertSee('(refunded)');
    }

    public function test_a_declined_card_is_recorded_and_can_be_tried_again(): void
    {
        $booking = $this->bookingWithCard();
        app(BookingService::class)->setStatus($booking, BookingStatus::NoShow);

        $this->partialMock(StripeService::class)->shouldReceive('chargeSavedCard')->once()->andThrow(CardException::factory(
            'Your card has insufficient funds.', 402, null, ['error' => ['message' => 'Your card has insufficient funds.', 'code' => 'card_declined']], null, 'card_declined', 'insufficient_funds',
        ));

        $fee = app(BookingFees::class)->charge($booking->fresh(), 'no_show', $this->owner);

        $this->assertSame('failed', $fee->status);
        $this->assertSame('The card was declined: Your card has insufficient funds.', $fee->failure);
        Notification::assertNotSentTo($booking->customer, BookingFeeCharged::class);
        $this->assertArrayHasKey('no_show', app(BookingFees::class)->available($booking->fresh()));   // still chargeable
    }

    public function test_each_fee_only_fits_what_happened(): void
    {
        $fees = app(BookingFees::class);

        // Cancelled two days ahead: inside the free period, so no late cancellation fee.
        $early = $this->bookingWithCard();
        app(BookingService::class)->cancel($early, 'shop');
        $this->assertSame([], $fees->available($early->fresh()));

        // Cancelled on the morning: a late cancellation, 50% of £20.
        $this->travelTo(CarbonImmutable::parse('2027-01-06 08:00', 'Europe/London'));
        $late = $this->bookingWithCard();
        app(BookingService::class)->cancel($late, 'shop');
        $this->assertSame(['late_cancel' => 1000], $fees->available($late->fresh()));

        // No card, nothing to charge.
        $noCard = $this->bookingWithCard('14:00');
        app(BookingService::class)->cancel($noCard, 'shop');
        $noCard->update(['stripe_payment_method_id' => null]);
        $this->assertSame([], $fees->available($noCard->fresh()));

        // A late arrival fee needs the fee switched on, and the appointment to have started.
        $this->shop->update(['late_arrival_fee_value' => 500]);
        $onTime = $this->bookingWithCard();
        $this->assertSame([], $fees->available($onTime->fresh()));
        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:20', 'Europe/London'));
        $this->assertSame(['late_arrival' => 500], $fees->available($onTime->fresh()));
    }

    public function test_only_owners_and_managers_can_charge_a_fee(): void
    {
        $booking = $this->bookingWithCard();
        app(BookingService::class)->setStatus($booking, BookingStatus::NoShow);
        $user = User::factory()->create();
        $this->barber->update(['user_id' => $user->id, 'role' => 'staff']);
        $this->partialMock(StripeService::class)->shouldNotReceive('chargeSavedCard');

        $this->actingAs($user);
        Volt::test('dashboard.calendar')->call('select', $booking->id)
            ->assertDontSee('Charge £15')
            ->call('chargeFee', 'no_show')->assertForbidden();
    }

    public function test_the_shop_sets_its_fees_in_settings(): void
    {
        $this->shop->update(['deposit_type' => DepositType::None]);
        $this->actingAs($this->owner);

        Volt::test('dashboard.settings')
            ->set('deposit_type', 'card')
            ->assertSee('Late arrival fee')
            ->set('fees.no_show', ['type' => 'fixed', 'value' => '12.50'])
            ->set('fees.late_cancel', ['type' => 'percent', 'value' => '150'])
            ->call('saveDeposits')
            ->assertHasErrors('fees.late_cancel.value')
            ->set('fees.late_cancel', ['type' => 'percent', 'value' => '50'])
            ->set('fees.late_arrival', ['type' => 'fixed', 'value' => ''])
            ->call('saveDeposits')
            ->assertHasNoErrors();

        $shop = $this->shop->fresh();
        $this->assertSame(DepositType::Card, $shop->deposit_type);
        $this->assertSame([1250, 'percent', 50, 0], [$shop->no_show_fee_value, $shop->late_cancel_fee_type, $shop->late_cancel_fee_value, $shop->late_arrival_fee_value]);
        $this->assertSame(1000, $shop->feeFor('late_cancel', 2000));
        $this->assertSame(800, $shop->feeFor('no_show', 800));   // never more than the booking costs

        $this->assertStringContainsString("£12.50 if you don't turn up", BookingFees::policySentence($shop));
    }

    private function webhook(string $type, array $object)
    {
        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => $type, 'account' => 'acct_test', 'data' => ['object' => $object]]);
        $t = time();

        return $this->call('POST', '/stripe/webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t=$t,v1=".hash_hmac('sha256', "$t.$payload", 'whsec_test'),
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }
}
