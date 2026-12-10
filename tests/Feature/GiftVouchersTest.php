<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\DepositType;
use App\Models\Booking;
use App\Models\GiftVoucher;
use App\Notifications\GiftVoucherIssued;
use App\Notifications\GiftVoucherSold;
use App\Services\BookingService;
use App\Services\GiftVouchers;
use App\Services\StripeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Stripe\Checkout\Session as CheckoutSession;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Gift vouchers: bought on a shop's website, used when booking online or marked off in the shop. */
class GiftVouchersTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.secret' => 'sk_test_dummy', 'services.stripe.webhook_secret' => 'whsec_test', 'platform.vouchers' => true]);
        $this->createShop(['name' => 'Glow Studio', 'email' => 'hello@glow.test', 'is_published' => true]);
        $this->shop->forceFill(['stripe_account_id' => 'acct_test', 'stripe_charges_enabled' => true, 'vouchers_enabled' => true])->save();
        Notification::fake();
    }

    /** Stripe Checkout, faked: creating a session, and finding it paid on return. */
    private function fakeStripe(): void
    {
        $this->partialMock(StripeService::class, function ($mock) {
            $mock->shouldReceive('createVoucherCheckout')->andReturnUsing(function (GiftVoucher $voucher) {
                $voucher->update(['stripe_checkout_session_id' => 'cs_test_1']);

                return CheckoutSession::constructFrom(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.test/cs_test_1']);
            });
            $mock->shouldReceive('retrieveShopCheckout')->andReturn(CheckoutSession::constructFrom(['id' => 'cs_test_1', 'payment_status' => 'paid', 'payment_intent' => 'pi_voucher']));
        });
    }

    private function voucher(int $amount = 3000, array $attributes = []): GiftVoucher
    {
        return $this->shop->giftVouchers()->create($attributes + [
            'amount' => $amount, 'balance' => $amount, 'currency' => 'gbp', 'buyer_name' => 'Sam Lee', 'buyer_email' => 'sam@example.com',
            'status' => GiftVoucher::ACTIVE, 'paid_at' => now(), 'expires_at' => now()->addYear(),
        ]);
    }

    private function webhook(string $type, array $object)
    {
        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
        $t = time();

        return $this->call('POST', '/stripe/webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t=$t,v1=".hash_hmac('sha256', "$t.$payload", 'whsec_test'),
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    public function test_buying_a_voucher_for_someone_emails_it_once_paid(): void
    {
        $this->fakeStripe();

        Volt::test('public.gift-vouchers', ['shop' => $this->shop])
            ->assertSee('£25')->assertSee('£100')
            ->set('amount', 5000)
            ->set('recipientName', 'Aoife Byrne')->set('recipientEmail', 'aoife@example.com')->set('message', 'Happy birthday!')
            ->set('buyerName', 'Sam Lee')->set('buyerEmail', 'Sam@Example.com')
            ->call('buy')
            ->assertRedirect('https://checkout.stripe.test/cs_test_1');

        $voucher = GiftVoucher::sole();
        $this->assertSame(GiftVoucher::PENDING, $voucher->status);
        $this->get($voucher->url())->assertNotFound();   // not until it's paid

        // Back from Stripe: the payment is checked, then the voucher shows.
        $this->get(route('voucher.paid', $voucher).'?session_id=cs_test_1')->assertRedirect(route('voucher.show', ['voucher' => $voucher, 'thanks' => 1]));
        $voucher->refresh();
        $this->assertSame(GiftVoucher::ACTIVE, $voucher->status);
        $this->assertSame('pi_voucher', $voucher->stripe_payment_intent_id);
        $this->assertTrue($voucher->expires_at->between(now()->addMonths(12)->startOfDay(), now()->addMonths(12)->endOfDay()));

        $this->get($voucher->url())->assertOk()->assertSee($voucher->displayCode())->assertSee('£50')->assertSee('Happy birthday!');

        Notification::assertSentOnDemand(GiftVoucherIssued::class, fn ($n, $c, $to) => $to->routes['mail'] === 'aoife@example.com' && ! $n->forBuyer);
        Notification::assertSentOnDemand(GiftVoucherIssued::class, fn ($n, $c, $to) => $to->routes['mail'] === 'sam@example.com' && $n->forBuyer);
        Notification::assertSentOnDemand(GiftVoucherSold::class, fn ($n, $c, $to) => $to->routes['mail'] === 'hello@glow.test');

        // The webhook arriving too changes nothing (and sends nothing twice).
        $this->webhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session', 'mode' => 'payment',
            'payment_status' => 'paid', 'payment_intent' => 'pi_voucher', 'metadata' => ['gift_voucher_id' => $voucher->id]])->assertOk();
        Notification::assertSentOnDemandTimes(GiftVoucherSold::class, 1);
    }

    public function test_the_webhook_activates_a_voucher_and_an_abandoned_checkout_is_removed(): void
    {
        $paid = $this->voucher(2500, ['status' => GiftVoucher::PENDING, 'stripe_checkout_session_id' => 'cs_paid', 'expires_at' => null]);
        $left = $this->voucher(2500, ['status' => GiftVoucher::PENDING, 'stripe_checkout_session_id' => 'cs_left', 'expires_at' => null]);

        // A forged session id for the voucher is ignored.
        $this->webhook('checkout.session.completed', ['id' => 'cs_other', 'object' => 'checkout.session', 'mode' => 'payment', 'payment_status' => 'paid',
            'payment_intent' => 'pi_x', 'metadata' => ['gift_voucher_id' => $paid->id]])->assertOk();
        $this->assertSame(GiftVoucher::PENDING, $paid->fresh()->status);

        $this->webhook('checkout.session.completed', ['id' => 'cs_paid', 'object' => 'checkout.session', 'mode' => 'payment', 'payment_status' => 'paid',
            'payment_intent' => 'pi_paid', 'metadata' => ['gift_voucher_id' => $paid->id]])->assertOk();
        $this->assertSame(GiftVoucher::ACTIVE, $paid->fresh()->status);

        $this->webhook('checkout.session.expired', ['id' => 'cs_left', 'object' => 'checkout.session', 'mode' => 'payment', 'payment_status' => 'unpaid',
            'metadata' => ['gift_voucher_id' => $left->id]])->assertOk();
        $this->assertNull($left->fresh());
    }

    public function test_a_voucher_pays_for_a_booking_first_and_goes_back_on_if_it_is_cancelled(): void
    {
        $this->shop->update(['deposit_type' => DepositType::Percent, 'deposit_value' => 50]);   // £10 deposit on the £20 haircut
        $voucher = $this->voucher(3000);

        $page = Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)->call('selectDate', '2027-01-06')->call('selectTime', '10:00')
            ->assertSee('Have a gift voucher?')
            ->set('voucherCode', 'nope')->call('applyVoucher')->assertHasErrors('voucherCode')
            ->set('voucherCode', strtolower($voucher->displayCode()))->call('applyVoucher')->assertHasNoErrors()
            ->assertSee('<strong>£20</strong> off', false)->assertSee('Confirm booking');   // the voucher covers it all: no deposit

        $page->set('name', 'Aoife')->set('email', 'aoife@example.com')->set('phone', '07700900123')->call('book');

        $booking = Booking::sole();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame(2000, $booking->voucher_amount);
        $this->assertSame(0, $booking->deposit_amount);
        $this->assertSame(0, $booking->balanceDue());
        $this->assertSame(1000, $voucher->fresh()->balance);

        app(BookingService::class)->cancel($booking, 'customer');
        app(BookingService::class)->cancel($booking->fresh(), 'customer');   // twice: only put back once
        $this->assertSame(3000, $voucher->fresh()->balance);
        $this->assertSame(0, (int) $voucher->uses()->sum('amount'));
    }

    public function test_a_small_voucher_leaves_a_smaller_deposit_to_pay(): void
    {
        $this->shop->update(['deposit_type' => DepositType::Percent, 'deposit_value' => 50]);
        $voucher = $this->voucher(400);

        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)->call('selectDate', '2027-01-06')->call('selectTime', '10:00')
            ->set('voucherCode', $voucher->code)->call('applyVoucher')
            ->set('name', 'Aoife')->set('email', 'aoife@example.com')->set('phone', '07700900123')
            ->call('book');

        $booking = Booking::sole();
        $this->assertSame(BookingStatus::PendingPayment, $booking->status);
        $this->assertSame(400, $booking->voucher_amount);
        $this->assertSame(600, $booking->deposit_amount);
        $this->assertSame(0, $voucher->fresh()->balance);

        // The deposit was never paid: the hold expires and the voucher money goes back.
        $this->travel(1)->hours();
        app(BookingService::class)->expireUnpaidHolds();
        $this->assertSame(400, $voucher->fresh()->balance);
    }

    public function test_expired_and_used_vouchers_are_refused(): void
    {
        $expired = $this->voucher(3000, ['expires_at' => now()->subDay()]);
        $used = $this->voucher(3000, ['balance' => 0]);
        $this->voucher(3000);   // so the box shows

        $page = Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)->call('selectDate', '2027-01-06')->call('selectTime', '10:00');
        $page->set('voucherCode', $expired->code)->call('applyVoucher')->assertHasErrors('voucherCode')->assertSee('This voucher expired on');
        $page->set('voucherCode', $used->code)->call('applyVoucher')->assertHasErrors('voucherCode')->assertSee('used up');
    }

    public function test_staff_mark_vouchers_off_in_the_shop_and_refund_unused_ones(): void
    {
        $voucher = $this->voucher(5000);
        $this->actingAs($this->owner);

        $page = Volt::test('dashboard.vouchers')
            ->set('code', strtolower(str_replace('-', ' ', $voucher->displayCode())))->call('find')
            ->assertSet('selectedId', $voucher->id)
            ->set('take', '60')->call('spend')->assertHasErrors('take')   // more than is on it
            ->set('take', '32.50')->set('takeNote', 'Cut and colour')->call('spend')->assertHasNoErrors();
        $this->assertSame(1750, $voucher->fresh()->balance);
        $this->assertSame($this->owner->id, $voucher->uses()->first()->user_id);
        $page->assertSee('Cut and colour');

        // Used vouchers can't be refunded; an unused one can.
        $unused = $this->voucher(2500, ['stripe_payment_intent_id' => 'pi_unused']);
        $this->partialMock(StripeService::class)->shouldReceive('refundVoucher')->once();
        Volt::test('dashboard.vouchers')->call('select', $unused->id)->call('refund');
        $this->assertSame(GiftVoucher::REFUNDED, $unused->fresh()->status);
        $this->assertSame(0, $unused->fresh()->balance);
    }

    public function test_switching_vouchers_off_for_everyone_stops_selling_and_online_use_but_not_the_shop(): void
    {
        $voucher = $this->voucher(3000);
        config(['platform.vouchers' => false]);

        $this->assertFalse(GiftVouchers::sellsOnline($this->shop));
        Volt::test('public.gift-vouchers', ['shop' => $this->shop])->assertSee("isn't selling gift vouchers online", false);
        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)->call('selectDate', '2027-01-06')->call('selectTime', '10:00')
            ->assertDontSee('Have a gift voucher?');

        // Already sold: still marked off in the shop.
        $this->actingAs($this->owner);
        Volt::test('dashboard.vouchers')->set('code', $voucher->code)->call('find')->set('take', '10')->call('spend')->assertHasNoErrors();
        $this->assertSame(2000, $voucher->fresh()->balance);

        // Admins switch it back on in Settings.
        $admin = \App\Models\User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);
        Volt::test('admin.settings')->set('vouchers', true)->call('save');
        $this->assertTrue(GiftVouchers::enabled());
    }

    public function test_the_website_section_links_to_the_buy_page_when_selling(): void
    {
        $this->actingAs($this->owner);
        $builder = Volt::test('dashboard.website')->call('add', 'vouchers');
        $i = collect($builder->get('site')['sections'])->search(fn ($s) => $s['type'] === 'vouchers');
        $builder->set("site.sections.$i.settings.amounts", '15')->call('publish');

        $this->get($this->shop->bookingUrl())
            ->assertSee(GiftVouchers::buyUrl($this->shop, 5000), false)   // the shop's own amounts, not the typed £15
            ->assertDontSee('£15');
    }

    public function test_the_dashboard_says_why_a_shop_isnt_selling(): void
    {
        $this->actingAs($this->owner);
        Volt::test('dashboard.vouchers')->assertSee('Selling on your website')->assertDontSee('Not selling yet');

        $this->shop->forceFill(['stripe_charges_enabled' => false])->save();
        Volt::test('dashboard.vouchers')->assertSee('Stripe is still checking your account');

        $this->shop->forceFill(['stripe_charges_enabled' => true, 'vouchers_enabled' => false])->save();
        Volt::test('dashboard.vouchers')->assertSee('Switch on');

        config(['platform.vouchers' => false]);
        $this->assertSame('Selling gift vouchers is switched off for every shop right now.', GiftVouchers::whyNotSelling($this->shop));
    }
}
