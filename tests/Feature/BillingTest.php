<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Notifications\SubscriptionPriceChanging;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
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
            'price' => ['id' => $price, 'object' => 'price', 'unit_amount' => $role === 'base' ? 2900 : 1000, 'metadata' => ['role' => $role]],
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

    private function webhook(string $type, array $object, string $secret = 'whsec_test')
    {
        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
        $t = time();
        $signature = hash_hmac('sha256', "$t.$payload", $secret);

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
        // A new owner finishes setting up: the last step, with no sidebar.
        $this->actingAs($this->owner)->get(route('dashboard'))->assertRedirect(route('onboarding.trial'));
        $this->get(route('onboarding.trial'))
            ->assertOk()
            ->assertSee('Start your 14-day free trial')
            ->assertSee('£29 a month')
            ->assertSee('Add card and start free trial')
            ->assertDontSee('Opening hours');   // no dashboard menu

        // The Billing page still works too.
        $this->get(route('dashboard.billing'))
            ->assertOk()
            ->assertSee('Start your 14-day free trial')
            ->assertSee('£29')
            ->assertSee('Add card and start free trial');

        // Managers aren't sent there, and nor is anyone once they've subscribed before.
        $manager = User::factory()->create();
        $this->barber(['user_id' => $manager->id, 'role' => 'manager']);
        $this->actingAs($manager)->get(route('dashboard'))->assertRedirect(route('dashboard.billing'));
        $this->get(route('onboarding.trial'))->assertRedirect(route('dashboard.billing'));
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

    /** Let the fake Stripe create prices (price_new_1, price_new_2, ...) and update the subscription. */
    private function fakePriceChanges(): void
    {
        $created = [];
        $this->stripe
            ->on('post', '/v1/prices', function ($params) use (&$created) {
                $id = 'price_new_'.(count($created) + 1);

                return $created[$id] = ['id' => $id, 'object' => 'price', 'unit_amount' => (int) $params['unit_amount'], 'currency' => $params['currency'], 'metadata' => $params['metadata']];
            })
            ->on('get', '/v1/prices/(price_new_\d+)', fn ($params, $m) => $created[$m[1]])
            ->on('get', '/v1/prices/price_base', ['id' => 'price_base', 'object' => 'price', 'product' => 'prod_1', 'unit_amount' => 2900, 'currency' => 'gbp', 'metadata' => ['role' => 'base']])
            ->on('post', '/v1/subscriptions/sub_123', function ($params) {
                foreach ($params['items'] as $change) {
                    foreach ($this->sub['items']['data'] as &$item) {
                        if ($item['id'] === $change['id']) {
                            $item['price']['id'] = $change['price'];
                        }
                    }
                }

                return $this->sub;
            });
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    public function test_prices_can_be_changed_from_the_terminal_and_existing_subscribers_moved(): void
    {
        Notification::fake();
        $this->subscribe('active');
        $this->barber();   // the subscription now has an extra-barber line too
        $this->fakePriceChanges();

        $this->artisan('billing:prices', ['--base' => '35', '--extra' => '12.50', '--move-existing' => true, '--notice' => 0])
            ->expectsOutput('STRIPE_PRICE_BASE=price_new_1')
            ->expectsOutput('STRIPE_PRICE_EXTRA_BARBER=price_new_2')
            ->assertSuccessful();

        [$base, $extra] = $this->stripe->sent('post', '/v1/prices');
        $this->assertSame([3500, 'base', 'prod_1', 'month'], [$base['unit_amount'], $base['metadata']['role'], $base['product'], $base['recurring']['interval']]);
        $this->assertSame([1250, 'extra_barber'], [$extra['unit_amount'], $extra['metadata']['role']]);
        $this->assertSame('price_new_1', config('billing.base_price'));

        // Existing subscriber emailed and moved from their next bill, nothing charged now.
        Notification::assertSentTo($this->owner, SubscriptionPriceChanging::class);
        $update = $this->stripe->sent('post', '/v1/subscriptions/sub_123')[0];
        $this->assertSame('none', $update['proration_behavior']);
        $this->assertEquals([['id' => 'si_base', 'price' => 'price_new_1'], ['id' => 'si_extra', 'price' => 'price_new_2']], $update['items']);
    }

    public function test_admin_changes_prices_for_new_sign_ups_only(): void
    {
        Notification::fake();
        $this->subscribe('active');
        $this->fakePriceChanges();

        $this->actingAs($this->admin())->get(route('admin.pricing'))->assertOk()->assertSee('£29');

        Volt::test('admin.pricing')
            ->set('base', '29')->set('extra', '10')->call('review')->assertHasErrors('base')   // unchanged
            ->set('base', '35')->set('extra', '12')->call('review')->assertHasNoErrors()
            ->call('changePrices');

        // Saved, so the new prices survive into later requests.
        config(['billing.base_price' => 'price_base']);
        \Illuminate\Support\Facades\Cache::flush();
        \App\Support\PlatformSettings::applyToConfig();
        $this->assertSame(['price_new_1', 'price_new_2'], [config('billing.base_price'), config('billing.extra_barber_price')]);

        // Current subscribers untouched; new checkouts use the new prices.
        Notification::assertNothingSent();
        $this->assertSame([], $this->stripe->sent('post', '/v1/subscriptions/sub_123'));
        $this->assertDatabaseHas('price_changes', ['base_amount' => 3500, 'extra_amount' => 1200, 'previous_base_amount' => 2900, 'applies_to' => 'new']);

        $other = Shop::factory()->create(['owner_id' => User::factory()->create()->id]);
        app(\App\Services\BillingService::class)->checkoutUrl($other);
        $this->assertSame('price_new_1', last($this->stripe->sent('post', '/v1/checkout/sessions'))['line_items'][0]['price']);
    }

    public function test_a_price_rise_for_everyone_gives_notice_then_moves_them(): void
    {
        Notification::fake();
        $this->subscribe('active');
        $this->barber();   // 2 barbers: £29 + £10 now
        $this->fakePriceChanges();

        $this->actingAs($this->admin());
        Volt::test('admin.pricing')
            ->set('base', '35')->set('extra', '12')->set('appliesTo', 'everyone')->set('notice', 30)
            ->call('review')->call('changePrices');

        // Told now, with their own new total...
        Notification::assertSentTo($this->owner, SubscriptionPriceChanging::class, function ($n) {
            $mail = $n->toMail($this->owner);
            $text = implode(' ', $mail->introLines);

            return $n->current === 3900 && $n->new === 4700
                && str_contains($text, '£39') && str_contains($text, '£47') && str_contains($text, now()->addDays(30)->format('j F Y'));
        });
        $this->assertSame([], $this->stripe->sent('post', '/v1/subscriptions/sub_123'));
        $this->actingAs($this->owner)->get(route('dashboard.billing'))->assertSee('Prices change on '.now()->addDays(30)->format('j F Y'));

        // ...nothing happens before the date...
        $this->travel(29)->days();
        $this->artisan('billing:apply-price-changes')->assertSuccessful();
        $this->assertSame([], $this->stripe->sent('post', '/v1/subscriptions/sub_123'));

        // ...then they move, from their next bill.
        $this->travel(2)->days();
        $this->artisan('billing:apply-price-changes')->assertSuccessful();
        $update = $this->stripe->sent('post', '/v1/subscriptions/sub_123')[0];
        $this->assertSame('none', $update['proration_behavior']);
        $this->assertNotNull(\App\Models\PriceChange::first()->applied_at);

        // Running again does nothing more.
        $this->artisan('billing:apply-price-changes');
        $this->assertCount(1, $this->stripe->sent('post', '/v1/subscriptions/sub_123'));
    }

    public function test_free_accounts_are_not_emailed_or_moved(): void
    {
        Notification::fake();
        $this->subscribe('active');
        $this->shop->forceFill(['billing_exempt' => true])->save();
        $this->fakePriceChanges();

        app(\App\Services\BillingService::class)->changePrices(3500, 1200, 'everyone', 0);

        Notification::assertNothingSent();
        $this->assertSame([], $this->stripe->sent('post', '/v1/subscriptions/sub_123'));
    }

    public function test_shops_on_older_prices_keep_them_when_adding_barbers(): void
    {
        $this->fakePriceChanges();
        // The prices this shop signed up on came from an earlier change.
        \App\Models\PriceChange::create(['base_price_id' => 'price_base', 'extra_price_id' => 'price_extra', 'base_amount' => 2900, 'extra_amount' => 1000, 'currency' => 'gbp', 'applies_to' => 'new']);
        $this->subscribe('active');

        app(\App\Services\BillingService::class)->changePrices(3500, 1200, 'new');
        $this->barber();

        $this->assertSame('price_extra', $this->stripe->sent('post', '/v1/subscription_items')[0]['price']);
    }

    public function test_a_saved_price_stripe_does_not_know_starts_a_new_product(): void
    {
        // e.g. a sandbox price still saved after switching to live keys.
        config(['billing.base_price' => 'price_sandbox']);
        $this->fakePriceChanges();
        $this->stripe
            ->on('get', '/v1/prices/price_sandbox', ['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => "No such price: 'price_sandbox'"]], 404)
            ->on('post', '/v1/products', ['id' => 'prod_live', 'object' => 'product']);

        app(\App\Services\BillingService::class)->changePrices(2500, 800, 'new');

        $this->assertCount(1, $this->stripe->sent('post', '/v1/products'));
        $this->assertSame('prod_live', $this->stripe->sent('post', '/v1/prices')[0]['product']);
        $this->assertSame('price_new_1', config('billing.base_price'));
    }

    public function test_plan_settings_can_be_changed(): void
    {
        $this->actingAs($this->admin());
        Volt::test('admin.pricing')->set('trialDays', 30)->set('graceDays', 7)->call('saveSettings')->assertHasNoErrors();

        config(['billing.trial_days' => 14, 'billing.grace_days' => 14]);
        \Illuminate\Support\Facades\Cache::flush();
        \App\Support\PlatformSettings::applyToConfig();
        $this->assertSame([30, 7], [config('billing.trial_days'), config('billing.grace_days')]);
    }

    public function test_only_admins_can_change_prices(): void
    {
        $this->actingAs($this->owner)->get(route('admin.pricing'))->assertNotFound();
    }

    public function test_billing_is_off_without_prices(): void
    {
        config(['billing.base_price' => null]);

        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertDontSee('Billing');
        $this->assertSame('free', $this->shop->billingState());
        $this->assertSame([], $this->stripe->requests);
    }

    public function test_paid_invoices_are_recorded_as_platform_income(): void
    {
        $this->shop->forceFill(['billing_customer_id' => 'cus_123'])->save();
        $invoice = ['id' => 'in_1', 'object' => 'invoice', 'customer' => 'cus_123', 'status' => 'paid', 'amount_paid' => 2900,
            'currency' => 'gbp', 'created' => now()->timestamp, 'status_transitions' => ['paid_at' => now()->timestamp]];

        $this->webhook('invoice.paid', $invoice)->assertOk();
        $this->webhook('invoice.paid', $invoice)->assertOk();   // Stripe retries: still one row
        $this->webhook('invoice.paid', ['customer' => 'cus_someone_else', 'id' => 'in_2'] + $invoice)->assertOk();
        $this->webhook('invoice.paid', ['amount_paid' => 0, 'id' => 'in_3'] + $invoice)->assertOk();   // trial invoice

        $payment = \App\Models\SubscriptionPayment::sole();
        $this->assertSame($this->shop->id, $payment->shop_id);
        $this->assertSame(2900, $payment->amount);
    }

    public function test_connect_webhook_events_are_accepted_with_their_own_secret(): void
    {
        config(['services.stripe.connect_webhook_secret' => 'whsec_connect']);
        $this->shop->forceFill(['stripe_account_id' => 'acct_1', 'stripe_charges_enabled' => false])->save();

        $this->webhook('account.updated', ['id' => 'acct_1', 'object' => 'account', 'charges_enabled' => true], 'whsec_connect')->assertOk();
        $this->assertTrue($this->shop->fresh()->stripe_charges_enabled);

        $this->webhook('account.updated', ['id' => 'acct_1', 'object' => 'account', 'charges_enabled' => false], 'whsec_wrong')->assertStatus(400);
        $this->assertTrue($this->shop->fresh()->stripe_charges_enabled);
    }
}
