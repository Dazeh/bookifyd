<?php

namespace Tests\Feature;

use App\Models\Referral;
use App\Models\Shop;
use App\Models\User;
use App\Notifications\ReferralRewarded;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\Fakes\FakeStripe;
use Tests\TestCase;

/** Shops inviting other businesses: longer trial for them, a month off for the inviter once they pay. */
class ReferralTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private FakeStripe $stripe;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.stripe.secret' => 'sk_test_fake',
            'services.stripe.webhook_secret' => 'whsec_test',
            'billing.base_price' => 'price_base',
            'billing.extra_barber_price' => 'price_extra',
            'billing.included_barbers' => 1,
            'billing.trial_days' => 14,
            'billing.referral_bonus_days' => 30,
        ]);

        $this->stripe = FakeStripe::install();
        $this->stripe
            ->on('get', '/v1/prices/price_base', ['id' => 'price_base', 'object' => 'price', 'unit_amount' => 2900, 'currency' => 'gbp'])
            ->on('get', '/v1/prices/price_extra', ['id' => 'price_extra', 'object' => 'price', 'unit_amount' => 1000, 'currency' => 'gbp'])
            ->on('post', '/v1/customers', ['id' => 'cus_new', 'object' => 'customer'])
            ->on('post', '/v1/checkout/sessions', ['id' => 'cs_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.test/cs_1'])
            ->on('post', '/v1/customers/([a-z_]+)/balance_transactions', fn ($params, $m) => ['id' => 'cbtxn_1', 'object' => 'customer_balance_transaction', 'customer' => $m[1], 'amount' => $params['amount']]);

        Notification::fake();

        // The inviting shop, already a paying customer.
        $this->createShop(['name' => 'Sharp Fade Barbers']);
        $this->shop->forceFill(['billing_customer_id' => 'cus_inviter', 'subscription_id' => 'sub_1', 'subscription_status' => 'active'])->save();
    }

    protected function tearDown(): void
    {
        FakeStripe::uninstall();
        parent::tearDown();
    }

    /** A new business owner signs up through the link and sets up their shop. */
    private function invitedShop(): Shop
    {
        $code = basename($this->shop->referralUrl());
        $newOwner = User::factory()->create();
        $this->actingAs($newOwner);

        Livewire::withCookies([Referral::COOKIE => $code])->test('onboarding.create-shop')
            ->assertSee('Sharp Fade Barbers invited you')
            ->assertSee('44 days free instead of 14')
            ->set('name', 'Nail Nook')->set('business_type', 'nail_salon')
            ->call('create')->assertHasNoErrors();

        return Shop::where('owner_id', $newOwner->id)->sole();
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

    private function paidInvoice(string $customer, int $amount, string $id = 'in_1'): array
    {
        return ['id' => $id, 'object' => 'invoice', 'customer' => $customer, 'status' => 'paid', 'amount_paid' => $amount,
            'currency' => 'gbp', 'created' => now()->timestamp, 'status_transitions' => ['paid_at' => now()->timestamp]];
    }

    public function test_the_invite_link_remembers_who_sent_them(): void
    {
        $link = $this->shop->referralUrl();
        $this->assertSame($link, $this->shop->fresh()->referralUrl());   // stable

        $this->get($link)->assertRedirect(route('register', ['type' => 'business']))
            ->assertCookie(Referral::COOKIE, $this->shop->referral_code);

        $this->get(route('referral', 'nosuchcode'))->assertRedirect(route('register', ['type' => 'business']))
            ->assertCookieMissing(Referral::COOKIE);

        // Already signed in: straight to setting up the business.
        $this->actingAs(User::factory()->create())->get($link)->assertRedirect(route('shop.create'));
    }

    public function test_an_invited_business_gets_a_longer_trial(): void
    {
        $shop = $this->invitedShop();

        $referral = Referral::sole();
        $this->assertSame($this->shop->id, $referral->referrer_shop_id);
        $this->assertSame($shop->id, $referral->referred_shop_id);
        $this->assertSame('pending', $referral->status);

        $this->get(route('dashboard.billing'))->assertSee('Start your 44-day free trial')->assertSee('because Sharp Fade Barbers invited you');

        $this->get(route('dashboard.billing.checkout'))->assertRedirect('https://checkout.stripe.test/cs_1');
        $session = collect($this->stripe->sent('post', '/v1/checkout/sessions'))->last();
        $this->assertSame(44, $session['subscription_data']['trial_period_days']);
    }

    public function test_you_cannot_invite_yourself(): void
    {
        $this->actingAs($this->owner);

        Livewire::withCookies([Referral::COOKIE => basename($this->shop->referralUrl())])->test('onboarding.create-shop')
            ->assertDontSee('invited you')
            ->set('name', 'Sharp Fade Two')->call('create');

        $this->assertSame(0, Referral::count());
    }

    public function test_the_inviter_gets_a_month_off_when_the_new_business_first_pays(): void
    {
        $shop = $this->invitedShop();
        $shop->forceFill(['billing_customer_id' => 'cus_invited'])->save();

        // The trial's £0 invoice doesn't count.
        $this->webhook('invoice.paid', $this->paidInvoice('cus_invited', 0, 'in_trial'))->assertOk();
        $this->assertSame('pending', Referral::sole()->status);
        $this->assertSame([], $this->stripe->sent('post', '/v1/customers/cus_inviter/balance_transactions'));

        // Their first real payment: the inviter's monthly price comes off their next bill.
        $this->webhook('invoice.paid', $this->paidInvoice('cus_invited', 2900))->assertOk();
        $this->webhook('invoice.paid', $this->paidInvoice('cus_invited', 2900))->assertOk();   // Stripe retrying
        $this->webhook('invoice.paid', $this->paidInvoice('cus_invited', 2900, 'in_2'))->assertOk();   // their next month

        $credits = $this->stripe->sent('post', '/v1/customers/cus_inviter/balance_transactions');
        $this->assertCount(1, $credits);
        $this->assertSame(-2900, (int) $credits[0]['amount']);
        $this->assertSame('gbp', $credits[0]['currency']);

        $referral = Referral::sole();
        $this->assertSame('rewarded', $referral->status);
        $this->assertSame(2900, $referral->credit_amount);
        Notification::assertSentTo($this->owner, ReferralRewarded::class, function ($n) {
            $mail = $n->toMail($this->owner);

            return str_contains($mail->subject, 'Nail Nook') && str_contains(implode(' ', $mail->introLines), '£29');
        });

        // The inviter sees it.
        $this->actingAs($this->owner);
        Volt::test('dashboard.referrals')->assertSee('Nail Nook')->assertSee('Month free: £29')->assertSee("You've earned", false);
    }

    public function test_the_invite_page_is_for_the_owner(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('dashboard.referrals'))->assertOk()
            ->assertSee($this->shop->fresh()->referralUrl())
            ->assertSee('44 days free instead of 14')
            ->assertSee('£29 off your bill');
        $this->get(route('dashboard'))->assertSee('Invite a business');

        $manager = \App\Models\Staff::factory()->create(['shop_id' => $this->shop->id, 'user_id' => User::factory()->create()->id, 'role' => 'manager']);
        $this->actingAs($manager->user)->get(route('dashboard.referrals'))->assertForbidden();
    }

    public function test_invite_links_are_off_without_billing(): void
    {
        config(['billing.referral_bonus_days' => 0]);

        $this->actingAs($this->owner);
        $this->get(route('dashboard.referrals'))->assertNotFound();
        $this->get(route('dashboard'))->assertDontSee('Invite a business');
    }
}
