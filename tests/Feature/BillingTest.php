<?php

namespace Tests\Feature;

use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesShop;
use Tests\Fakes\FakeStripe;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private FakeStripe $stripe;

    /** The shop's subscription as the fake Stripe holds it. */
    private array $sub;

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
            'billing.grace_days' => 14,
        ]);

        $this->stripe = FakeStripe::install();
        $this->stripe
            ->on('get', '/v1/prices/price_base', ['id' => 'price_base', 'object' => 'price', 'unit_amount' => 2900, 'currency' => 'gbp', 'metadata' => ['role' => 'base']])
            ->on('get', '/v1/prices/price_extra', ['id' => 'price_extra', 'object' => 'price', 'unit_amount' => 1000, 'currency' => 'gbp', 'metadata' => ['role' => 'extra_barber']])
            ->on('post', '/v1/customers', ['id' => 'cus_123', 'object' => 'customer'])
            ->on('post', '/v1/checkout/sessions', ['id' => 'cs_123', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.test/cs_123'])
            ->on('post', '/v1/billing_portal/sessions', ['id' => 'bps_1', 'object' => 'billing_portal.session', 'url' => 'https://billing.stripe.test/portal'])
            ->on('get', '/v1/subscriptions/sub_123', fn () => $this->sub)
            ->on('post', '/v1/subscription_items', function ($params) {
                $item = $this->item('si_extra', 'price_extra', 'extra_barber', (int) $params['quantity']);
                $this->sub['items']['data'][] = $item;

                return $item;
            })
            ->on('post', '/v1/subscription_items/([a-z_]+)', function ($params, $m) {
                foreach ($this->sub['items']['data'] as &$item) {
                    if ($item['id'] === $m[1]) {
                        $item['quantity'] = (int) $params['quantity'];

                        return $item;
                    }
                }
            })
            ->on('delete', '/v1/subscription_items/([a-z_]+)', function ($params, $m) {
                $this->sub['items']['data'] = array_values(array_filter($this->sub['items']['data'], fn ($i) => $i['id'] !== $m[1]));

                return ['id' => $m[1], 'object' => 'subscription_item', 'deleted' => true];
            });

        $this->createShop(['name' => 'Sharp Fade Barbers', 'phone' => '028 9000 0000']);   // one barber, Jo
        $this->sub = $this->subscription('trialing');
    }

    protected function tearDown(): void
    {
        FakeStripe::uninstall();
        parent::tearDown();
    }

    private function item(string $id, string $price, string $role, int $quantity): array
    {
        return [
            'id' => $id, 'object' => 'subscription_item', 'quantity' => $quantity,
            'current_period_end' => now()->addMonth()->timestamp,
            'price' => ['id' => $price, 'object' => 'price', 'metadata' => ['role' => $role]],
        ];
    }

    private function subscription(string $status, array $overrides = []): array
    {
        return array_replace([
            'id' => 'sub_123', 'object' => 'subscription', 'customer' => 'cus_123', 'status' => $status,
            'trial_end' => now()->addDays(14)->timestamp,
            'metadata' => ['shop_id' => (string) $this->shop->id],
            'items' => ['object' => 'list', 'data' => [$this->item('si_base', 'price_base', 'base', 1)]],
        ], $overrides);
    }

    /** Put the shop on the fake subscription, as after a completed checkout. */
    private function subscribe(string $status = 'trialing'): void
    {
        $this->sub = $this->subscription($status);
        $this->shop->forceFill(['billing_customer_id' => 'cus_123'])->save();
        app(\App\Services\BillingService::class)->syncSubscription('sub_123');
        $this->shop->refresh();
    }

    private function webhook(string $type, array $object)
    {
        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
        $t = time();
        $signature = hash_hmac('sha256', "$t.$payload", 'whsec_test');

        return $this->call('POST', '/stripe/webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t=$t,v1=$signature",
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    private function barber(array $attributes = []): Staff
    {
        return Staff::factory()->create(['shop_id' => $this->shop->id] + $attributes);
    }

    /* ------------------------------------------------------------ signing up */

    public function test_without_a_subscription_the_dashboard_asks_for_a_card(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard'))->assertRedirect(route('dashboard.billing'));

        $this->get(route('dashboard.billing'))
            ->assertOk()
            ->assertSee('Start your 14-day free trial')
            ->assertSee('£29')
            ->assertSee('Add card and start free trial');
    }

    public function test_checkout_starts_a_trial_with_the_card_taken_up_front(): void
    {
        $this->barber();   // two barbers: one included, one extra

        $this->actingAs($this->owner)->get(route('dashboard.billing.checkout'))
            ->assertRedirect('https://checkout.stripe.test/cs_123');

        $customer = $this->stripe->sent('post', '/v1/customers')[0];
        $this->assertSame($this->owner->email, $customer['email']);
        $this->assertSame('cus_123', $this->shop->fresh()->billing_customer_id);

        $session = $this->stripe->sent('post', '/v1/checkout/sessions')[0];
        $this->assertSame('subscription', $session['mode']);
        $this->assertSame('always', $session['payment_method_collection']);
        $this->assertSame(14, $session['subscription_data']['trial_period_days']);
        $this->assertEquals([['price' => 'price_base', 'quantity' => 1], ['price' => 'price_extra', 'quantity' => 1]], $session['line_items']);
    }

    public function test_returning_from_checkout_records_the_trial(): void
    {
        $this->shop->forceFill(['billing_customer_id' => 'cus_123'])->save();
        $this->stripe->on('get', '/v1/checkout/sessions/cs_123', fn () => [
            'id' => 'cs_123', 'object' => 'checkout.session', 'mode' => 'subscription',
            'client_reference_id' => (string) $this->shop->id, 'subscription' => $this->sub,
        ]);

        $this->actingAs($this->owner)->get(route('dashboard.billing.return', ['session_id' => 'cs_123']))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'free trial has started'));

        $shop = $this->shop->fresh();
        $this->assertSame('trialing', $shop->billingState());
        $this->assertSame('sub_123', $shop->subscription_id);
        $this->assertTrue($shop->trial_ends_at->isSameDay(now()->addDays(14)));

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_a_checkout_for_another_shop_is_rejected(): void
    {
        $this->stripe->on('get', '/v1/checkout/sessions/cs_other', fn () => [
            'id' => 'cs_other', 'object' => 'checkout.session', 'mode' => 'subscription',
            'client_reference_id' => '999', 'subscription' => $this->sub,
        ]);

        $this->actingAs($this->owner)->get(route('dashboard.billing.return', ['session_id' => 'cs_other']))
            ->assertRedirect(route('dashboard.billing'))
            ->assertSessionHas('error');

        $this->assertNull($this->shop->fresh()->subscription_id);
    }

    public function test_only_the_owner_can_manage_billing(): void
    {
        $manager = User::factory()->create();
        $this->barber(['user_id' => $manager->id, 'role' => 'manager']);
        $this->subscribe();

        $this->actingAs($manager)->get(route('dashboard.billing.checkout'))->assertForbidden();
        $this->actingAs($manager)->get(route('dashboard.billing.portal'))->assertForbidden();
        $this->actingAs($manager)->get(route('dashboard.billing'))->assertOk()->assertSee('Only the owner');
    }

    public function test_coming_back_after_cancelling_gets_no_second_trial(): void
    {
        $this->subscribe('canceled');

        $this->actingAs($this->owner)->get(route('dashboard'))->assertRedirect(route('dashboard.billing'));
        $this->get(route('dashboard.billing.checkout'));

        $session = $this->stripe->sent('post', '/v1/checkout/sessions')[0];
        $this->assertArrayNotHasKey('trial_period_days', $session['subscription_data']);
    }

    /* ------------------------------------------------------------ extra barbers */

    public function test_extra_barbers_are_added_to_the_bill_with_proration(): void
    {
        $this->subscribe();

        $second = $this->barber();
        $item = $this->stripe->sent('post', '/v1/subscription_items')[0];
        $this->assertSame(['subscription' => 'sub_123', 'price' => 'price_extra', 'quantity' => 1, 'proration_behavior' => 'create_prorations'], $item);

        $third = $this->barber();
        $this->assertSame(['quantity' => 2, 'proration_behavior' => 'create_prorations'], $this->stripe->sent('post', '/v1/subscription_items/si_extra')[0]);

        $third->update(['is_active' => false]);
        $this->assertSame(1, $this->stripe->sent('post', '/v1/subscription_items/si_extra')[1]['quantity']);

        $second->delete();
        $this->assertSame(['proration_behavior' => 'create_prorations'], $this->stripe->sent('delete', '/v1/subscription_items/si_extra')[0]);
        $this->assertSame(0, $this->shop->fresh()->billed_extra_barbers);
    }

    public function test_barbers_within_the_plan_cost_nothing_extra(): void
    {
        $this->subscribe();

        $this->barber(['is_bookable' => false]);   // e.g. a receptionist
        $this->barber(['is_active' => false]);

        $this->assertSame([], $this->stripe->sent('post', '/v1/subscription_items'));
    }

    public function test_billing_page_shows_the_monthly_total(): void
    {
        $this->subscribe();
        $this->barber();
        $this->barber();

        $this->actingAs($this->owner)->get(route('dashboard.billing'))
            ->assertSee('Free trial')
            ->assertSeeInOrder(['£29', '2 × £10', '£20', 'Total per month', '£49']);
    }

    /* ------------------------------------------------------------ failed payments */

    public function test_a_failed_payment_gives_a_grace_period_then_pauses_the_site(): void
    {
        $this->subscribe('active');
        $this->shop->update(['is_published' => true]);

        $this->webhook('customer.subscription.updated', $this->subscription('past_due'))->assertOk();

        $shop = $this->shop->fresh();
        $this->assertSame('grace', $shop->billingState());
        $this->assertTrue($shop->graceEndsAt()->isSameDay(now()->addDays(14)));

        // During the grace period: site up, dashboard works with a warning.
        $this->get($shop->bookingUrl())->assertOk()->assertSee('Haircut');
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('Your last payment failed');
        auth()->logout();

        // Two weeks on and still unpaid: site paused, hidden from the marketplace, dashboard sends them to Billing.
        Carbon::setTestNow(now()->addDays(15));
        $this->assertSame('suspended', $shop->fresh()->billingState());
        $this->get($shop->bookingUrl())->assertStatus(503)->assertSee('temporarily unavailable')->assertSee('028 9000 0000')->assertDontSee('payment');
        $this->get(route('explore'))->assertDontSee('Sharp Fade Barbers');
        $this->actingAs($this->owner)->get(route('dashboard'))->assertRedirect(route('dashboard.billing'));
        $this->get(route('dashboard.billing'))->assertSee('Your website is paused')->assertSee('Update card');

        // The team can still see their own site.
        $this->get($shop->bookingUrl())->assertOk();
        auth()->logout();

        // They pay: everything comes straight back.
        $this->webhook('customer.subscription.updated', $this->subscription('active'))->assertOk();
        $this->assertSame('active', $this->shop->fresh()->billingState());
        $this->assertNull($this->shop->fresh()->payment_failed_at);
        $this->get($shop->bookingUrl())->assertOk()->assertSee('Haircut');
    }

    public function test_cancelling_pauses_the_site(): void
    {
        $this->subscribe('active');
        $this->shop->update(['is_published' => true]);

        $this->webhook('customer.subscription.deleted', $this->subscription('canceled'))->assertOk();

        $this->assertSame('suspended', $this->shop->fresh()->billingState());
        $this->get($this->shop->bookingUrl())->assertStatus(503);
        $this->actingAs($this->owner)->get(route('dashboard.billing'))->assertSee('Your subscription has ended')->assertSee('Subscribe');
    }

    public function test_webhooks_for_someone_elses_customer_are_ignored(): void
    {
        $this->subscribe('active');

        $this->webhook('customer.subscription.updated', $this->subscription('canceled', ['customer' => 'cus_intruder']))->assertOk();

        $this->assertSame('active', $this->shop->fresh()->billingState());
    }

    /* ------------------------------------------------------------ prices */

    public function test_prices_can_be_changed_and_existing_subscribers_moved(): void
    {
        $this->subscribe('active');
        $this->barber();   // the subscription now has an extra-barber line too

        $created = 0;
        $this->stripe
            ->on('post', '/v1/prices', function ($params) use (&$created) {
                return ['id' => 'price_new_'.(++$created), 'object' => 'price'] + $params;
            })
            ->on('get', '/v1/prices/price_base', ['id' => 'price_base', 'object' => 'price', 'product' => 'prod_1', 'unit_amount' => 2900, 'currency' => 'gbp'])
            ->on('post', '/v1/subscriptions/sub_123', fn () => $this->sub);

        $this->artisan('billing:prices', ['--base' => '35', '--extra' => '12.50', '--move-existing' => true])
            ->expectsOutput('STRIPE_PRICE_BASE=price_new_1')
            ->expectsOutput('STRIPE_PRICE_EXTRA_BARBER=price_new_2')
            ->assertSuccessful();

        [$base, $extra] = $this->stripe->sent('post', '/v1/prices');
        $this->assertSame([3500, 'base', 'prod_1', 'month'], [$base['unit_amount'], $base['metadata']['role'], $base['product'], $base['recurring']['interval']]);
        $this->assertSame([1250, 'extra_barber'], [$extra['unit_amount'], $extra['metadata']['role']]);

        // Existing subscriber moved from their next bill, nothing charged now.
        $update = $this->stripe->sent('post', '/v1/subscriptions/sub_123')[0];
        $this->assertSame('none', $update['proration_behavior']);
        $this->assertEquals([['id' => 'si_base', 'price' => 'price_new_1'], ['id' => 'si_extra', 'price' => 'price_new_2']], $update['items']);
    }

    public function test_billing_is_off_without_prices(): void
    {
        config(['billing.base_price' => null]);

        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertDontSee('Billing');
        $this->assertSame('free', $this->shop->billingState());
        $this->assertSame([], $this->stripe->requests);
    }
}
