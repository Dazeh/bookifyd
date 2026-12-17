<?php

namespace Tests\Feature;

use App\Models\SignupCode;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\Fakes\FakeStripe;
use Tests\TestCase;

class SignupOfferTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private FakeStripe $stripe;

    private array $sub;

    /** @var array<int, array> coupons created, in order */
    private array $coupons = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.stripe.secret' => 'sk_test_fake',
            'billing.base_price' => 'price_base',
            'billing.extra_barber_price' => 'price_extra',
            'billing.included_barbers' => 1,
            'billing.trial_days' => 14,
        ]);

        $this->stripe = FakeStripe::install()
            ->on('get', '/v1/prices/price_base', ['id' => 'price_base', 'object' => 'price', 'unit_amount' => 2900, 'currency' => 'gbp'])
            ->on('get', '/v1/prices/price_extra', ['id' => 'price_extra', 'object' => 'price', 'unit_amount' => 1000, 'currency' => 'gbp'])
            ->on('post', '/v1/customers', ['id' => 'cus_123', 'object' => 'customer'])
            ->on('post', '/v1/checkout/sessions', ['id' => 'cs_123', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.test/cs_123'])
            ->on('get', '/v1/subscriptions/sub_123', fn () => $this->sub)
            ->on('post', '/v1/coupons', function ($params) {
                $this->coupons[] = $params;

                return ['id' => 'coupon_'.count($this->coupons), 'object' => 'coupon'];
            })
            ->on('post', '/v1/subscriptions/sub_123', function ($params) {
                if (! empty($params['discounts'])) {
                    $this->sub['discounts'] = [$this->discount(end($this->coupons))];
                }

                return $this->sub;
            });

        $this->createShop(['name' => 'Sharp Fade Barbers']);
        $this->sub = $this->subscription();
    }

    protected function tearDown(): void
    {
        FakeStripe::uninstall();
        parent::tearDown();
    }

    private function subscription(array $overrides = []): array
    {
        return array_replace([
            'id' => 'sub_123', 'object' => 'subscription', 'customer' => 'cus_123', 'status' => 'trialing',
            'trial_end' => now()->addDays(14)->timestamp,
            'metadata' => ['shop_id' => (string) $this->shop->id],
            'discounts' => [],
            'items' => ['object' => 'list', 'data' => [[
                'id' => 'si_base', 'object' => 'subscription_item', 'quantity' => 1, 'current_period_end' => now()->addDays(14)->timestamp,
                'price' => ['id' => 'price_base', 'object' => 'price', 'unit_amount' => 2900, 'metadata' => ['role' => 'base']],
            ]]],
        ], $overrides);
    }

    private function discount(array $coupon): array
    {
        return ['id' => 'di_1', 'object' => 'discount', 'end' => now()->addMonths($coupon['duration_in_months'])->timestamp, 'source' => ['type' => 'coupon', 'coupon' => [
            'object' => 'coupon', 'percent_off' => $coupon['percent_off'], 'amount_off' => null, 'currency' => null,
            'duration' => $coupon['duration'], 'duration_in_months' => $coupon['duration_in_months'], 'metadata' => $coupon['metadata'] ?? [],
        ]]];
    }

    private function code(array $attributes = []): SignupCode
    {
        return SignupCode::create($attributes + ['code' => 'LAUNCH20', 'percent_off' => 20, 'months' => 3]);
    }

    /** Enter the code, check out, then come back with a subscription on trial. */
    private function subscribe(string $code = 'launch20'): void
    {
        $this->actingAs($this->owner);
        Volt::test('billing.signup-code')->set('code', $code)->call('apply')->assertHasNoErrors();
        $this->get(route('dashboard.billing.checkout'))->assertRedirect('https://checkout.stripe.test/cs_123');
        app(BillingService::class)->syncSubscription('sub_123');
        $this->shop->refresh();
    }

    public function test_admin_creates_switches_off_and_deletes_codes(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        Volt::test('admin.pricing')
            ->set('newCode', 'launch 20')->set('newPercent', '20')->set('newMonths', 3)->set('newExpires', now()->addDays(10)->toDateString())->set('newMaxUses', '50')->set('newNote', 'Expo flyers')
            ->call('createCode')->assertHasNoErrors()
            ->set('newCode', 'LAUNCH20')->call('createCode')->assertHasErrors('newCode')       // taken
            ->set('newCode', 'NO WAY!')->call('createCode')->assertHasErrors('newCode');        // bad characters

        $code = SignupCode::sole();
        $this->assertSame(['LAUNCH20', 20, 3, 50, 'Expo flyers'], [$code->code, $code->percent_off, $code->months, $code->max_uses, $code->note]);
        $this->get(route('admin.pricing'))->assertSee('LAUNCH20')->assertSee('20% off your first 3 months')->assertSee('0 of 50');

        Volt::test('admin.pricing')->call('toggleCode', $code->id);
        $this->assertFalse($code->fresh()->is_active);

        Volt::test('admin.pricing')->call('deleteCode', $code->id);
        $this->assertSame(0, SignupCode::count());
    }

    public function test_businesses_enter_a_code_and_get_told_when_it_is_wrong(): void
    {
        $this->code(['max_uses' => 1]);
        SignupCode::create(['code' => 'OLD', 'percent_off' => 50, 'months' => 1, 'expires_on' => now()->subDay()]);
        SignupCode::create(['code' => 'OFF', 'percent_off' => 50, 'months' => 1, 'is_active' => false]);
        $this->actingAs($this->owner);

        $this->get(route('onboarding.trial'))->assertSee('Have a code?');

        Volt::test('billing.signup-code')->set('code', 'NOPE')->call('apply')->assertHasErrors(['code' => "We don't recognise that code."]);
        Volt::test('billing.signup-code')->set('code', 'old')->call('apply')->assertHasErrors('code');
        Volt::test('billing.signup-code')->set('code', 'off')->call('apply')->assertHasErrors(['code' => 'That code has ended.']);
        $this->assertNull($this->shop->fresh()->signup_code_id);

        Volt::test('billing.signup-code')->set('code', ' Launch20 ')->call('apply')->assertHasNoErrors()
            ->assertSee('LAUNCH20: 20% off your first 3 months');
        $this->assertSame(20, $this->shop->fresh()->signup_offer_percent);
        $this->get(route('dashboard.billing'))->assertSee('LAUNCH20: 20% off your first 3 months');

        // Taken back off, then on again.
        Volt::test('billing.signup-code')->call('remove')->assertSee('Have a code?');
        $this->assertNull($this->shop->fresh()->signup_code_id);
        Volt::test('billing.signup-code')->set('code', 'LAUNCH20')->call('apply')->assertHasNoErrors();

        // Used up now (its one use is this shop's), so another business can't have it.
        $other = $this->createShop(['name' => 'Other']);
        $this->actingAs($this->owner);
        Volt::test('billing.signup-code')->set('code', 'LAUNCH20')->call('apply')->assertHasErrors(['code' => 'That code has been used up.']);
    }

    public function test_a_link_with_the_code_fills_it_in(): void
    {
        $this->code();

        $this->actingAs($this->owner)->get(route('onboarding.trial', ['code' => 'launch20']))
            ->assertSee('LAUNCH20: 20% off your first 3 months');
        $this->assertSame(20, $this->shop->fresh()->signup_offer_percent);
    }

    public function test_without_a_code_there_is_no_discount(): void
    {
        $this->code();
        $this->actingAs($this->owner)->get(route('dashboard.billing.checkout'));
        app(BillingService::class)->syncSubscription('sub_123');
        $this->travel(13)->days();

        $this->artisan('billing:apply-signup-offers')->expectsOutput('Applied 0 sign-up offers.');
        $this->assertSame([], $this->coupons);
    }

    public function test_the_discount_is_added_just_before_the_trial_ends(): void
    {
        $this->code();
        $this->subscribe();

        // Kept on the shop, but not on the subscription yet: the trial would use up its months.
        $this->assertSame(20, $this->shop->signup_offer_percent);
        $this->assertSame(3, $this->shop->signup_offer_months);
        $session = $this->stripe->sent('post', '/v1/checkout/sessions')[0];
        $this->assertArrayNotHasKey('discounts', $session);
        $this->assertSame([], $this->coupons);

        // ...so Checkout says it in words, or the owner thinks the code didn't work.
        $this->assertSame(
            'Code LAUNCH20 applied: 20% off your first 3 months. Your first payment on '.now()->addDays(14)->format('j F Y')
                .' will be £23.20 instead of £29. The discount appears on your invoices from then on.',
            $session['custom_text']['submit']['message'],
        );

        // Switching the code off later doesn't take it away, and it can't be changed once subscribed.
        SignupCode::query()->update(['is_active' => false, 'percent_off' => 50]);
        $this->get(route('dashboard.billing'))->assertSee('Your sign-up offer, 20% off your first 3 months, starts with that payment.')->assertDontSee('Have a code?');
        $this->assertSame('Codes are only for new subscriptions.', app(BillingService::class)->redeemSignupCode($this->shop, 'LAUNCH20'));

        // Not yet: twelve days of trial left.
        $this->artisan('billing:apply-signup-offers')->assertSuccessful();
        $this->assertSame([], $this->coupons);

        // Two days before the trial ends, it goes on.
        $this->travel(12)->days();
        $this->artisan('billing:apply-signup-offers')->expectsOutput('Applied 1 sign-up offer.')->assertSuccessful();

        $this->assertCount(1, $this->coupons);
        $this->assertEquals(['percent_off' => 20, 'duration' => 'repeating', 'duration_in_months' => 3], array_intersect_key($this->coupons[0], array_flip(['percent_off', 'duration', 'duration_in_months'])));
        $this->assertSame('signup_offer', $this->coupons[0]['metadata']['purpose']);
        $this->assertSame([['coupon' => 'coupon_1']], $this->stripe->sent('post', '/v1/subscriptions/sub_123')[0]['discounts']);

        $shop = $this->shop->fresh();
        $this->assertNotNull($shop->signup_offer_applied_at);
        $this->assertSame('20% off for 3 months', $shop->discount_label);

        // Only once.
        $this->artisan('billing:apply-signup-offers')->expectsOutput('Applied 0 sign-up offers.');
        $this->assertCount(1, $this->coupons);
    }

    public function test_a_discount_an_admin_already_gave_is_left_alone(): void
    {
        $this->code();
        $this->subscribe();
        $this->shop->forceFill(['discount_label' => 'Free for 6 months'])->save();
        $this->travel(13)->days();

        $this->artisan('billing:apply-signup-offers')->assertSuccessful();

        $this->assertSame([], $this->coupons);
        $this->assertNotNull($this->shop->fresh()->signup_offer_applied_at);
        $this->assertSame('Free for 6 months', $this->shop->fresh()->discount_label);
    }

    public function test_without_a_trial_the_discount_goes_on_at_checkout(): void
    {
        config(['billing.trial_days' => 0]);
        $this->code();

        $this->actingAs($this->owner);
        Volt::test('billing.signup-code')->set('code', 'LAUNCH20')->call('apply');
        $this->get(route('dashboard.billing.checkout'));

        $session = $this->stripe->sent('post', '/v1/checkout/sessions')[0];
        $this->assertSame([['coupon' => 'coupon_1']], $session['discounts']);
        $this->assertArrayNotHasKey('trial_period_days', $session['subscription_data']);

        // Back from Stripe with the coupon on: it's marked as used, so the hourly job leaves it.
        $this->sub = $this->subscription(['status' => 'active', 'trial_end' => null, 'discounts' => [$this->discount($this->coupons[0])]]);
        app(BillingService::class)->syncSubscription('sub_123');

        $this->assertNotNull($this->shop->fresh()->signup_offer_applied_at);
        $this->assertSame(0, app(BillingService::class)->shopsDueSignupOffer()->count());
    }

    public function test_no_codes_after_cancelling_or_for_free_accounts(): void
    {
        $this->code();
        $this->shop->forceFill(['billing_customer_id' => 'cus_123', 'subscription_id' => 'sub_old', 'subscription_status' => 'canceled', 'trial_ends_at' => now()->subMonths(2)])->save();

        $this->actingAs($this->owner)->get(route('dashboard.billing'))->assertDontSee('Have a code?');
        $this->assertSame('Codes are only for new subscriptions.', app(BillingService::class)->redeemSignupCode($this->shop, 'LAUNCH20'));

        $free = $this->createShop(['name' => 'Free Shop']);
        $free->forceFill(['billing_exempt' => true])->save();
        $this->assertNotNull(app(BillingService::class)->redeemSignupCode($free, 'LAUNCH20'));
    }
}
