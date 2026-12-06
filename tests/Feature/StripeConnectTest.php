<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\Fakes\FakeStripe;
use Tests\TestCase;

class StripeConnectTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private FakeStripe $stripe;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.secret' => 'sk_test_fake']);
        $this->createShop(['country' => 'GB', 'currency' => 'gbp']);

        $this->stripe = FakeStripe::install()
            ->on('post', '/v2/core/accounts', ['id' => 'acct_123', 'object' => 'v2.core.account'])
            ->on('post', '/v1/account_links', ['object' => 'account_link', 'url' => 'https://connect.stripe.test/setup/acct_123'])
            ->on('get', '/v1/accounts/acct_123', ['id' => 'acct_123', 'object' => 'account', 'charges_enabled' => true]);
    }

    protected function tearDown(): void
    {
        FakeStripe::uninstall();
        parent::tearDown();
    }

    public function test_connecting_creates_a_v2_account_and_sends_the_owner_to_stripe(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard.stripe.connect'))
            ->assertRedirect('https://connect.stripe.test/setup/acct_123');

        $this->assertSame('acct_123', $this->shop->fresh()->stripe_account_id);

        [$account] = $this->stripe->sent('post', '/v2/core/accounts');
        $this->assertSame('express', $account['dashboard']);
        $this->assertSame('gb', $account['identity']['country']);
        $this->assertSame(['fees_collector' => 'stripe', 'losses_collector' => 'stripe'], $account['defaults']['responsibilities']);
        $this->assertTrue($account['configuration']['merchant']['capabilities']['card_payments']['requested']);

        [$link] = $this->stripe->sent('post', '/v1/account_links');
        $this->assertSame('acct_123', $link['account']);
        $this->assertSame('account_onboarding', $link['type']);
    }

    public function test_coming_back_reuses_the_account_and_records_that_it_can_take_payments(): void
    {
        $this->shop->forceFill(['stripe_account_id' => 'acct_123'])->save();

        $this->actingAs($this->owner)->get(route('dashboard.stripe.connect'))->assertRedirect();
        $this->assertCount(0, $this->stripe->sent('post', '/v2/core/accounts'));

        $this->get(route('dashboard.stripe.return'))->assertRedirect(route('dashboard.settings'));
        $this->assertTrue($this->shop->fresh()->stripe_charges_enabled);
    }

    public function test_the_payouts_box_updates_when_the_owner_comes_back_to_the_tab(): void
    {
        $this->actingAs($this->owner);
        $box = Volt::test('dashboard.payouts')->assertSee('Connect Stripe');

        // Stripe setup was started in another tab but not finished: Stripe is asked directly.
        $this->shop->forceFill(['stripe_account_id' => 'acct_123'])->save();
        $box->call('check')->assertSee('Stripe is connected')->assertSee('Open Stripe dashboard');
        $this->assertTrue($this->shop->fresh()->stripe_charges_enabled);

        // Further checks don't call Stripe again once connected.
        $box->call('check');
        $this->assertCount(1, $this->stripe->sent('get', '/v1/accounts/acct_123'));
    }

    public function test_settings_walks_the_owner_through_connecting_stripe_then_choosing_a_deposit(): void
    {
        $this->actingAs($this->owner);

        $this->get(route('dashboard.settings'))->assertOk()
            ->assertSeeInOrder(['Payments &amp; deposits', 'Not set up', 'Connect Stripe', 'About 5 minutes', 'Choose a deposit'], false)
            ->assertDontSee('Connect Stripe to start taking deposits');   // no warning while deposits are off

        // Picking a deposit before connecting is allowed, with a nudge at the top of the page.
        Volt::test('dashboard.settings')->set('deposit_type', 'percent')->set('deposit_percent', 25)->call('saveDeposits')->assertHasNoErrors();
        $this->assertSame([\App\Enums\DepositType::Percent, 25], [$this->shop->fresh()->deposit_type, $this->shop->fresh()->deposit_value]);
        $this->get(route('dashboard.settings'))->assertSee('Connect Stripe to start taking deposits');

        Volt::test('dashboard.settings')->set('deposit_type', 'fixed')->set('deposit_fixed', 'five')->call('saveDeposits')->assertHasErrors('deposit_fixed');

        $this->shop->forceFill(['stripe_account_id' => 'acct_123', 'stripe_charges_enabled' => true])->save();
        $this->get(route('dashboard.settings'))->assertSee('Taking payments')->assertSee('Stripe is connected')
            ->assertDontSee('Connect Stripe to start taking deposits');
    }

    public function test_status_checks_are_rate_limited(): void
    {
        $this->stripe->on('get', '/v1/accounts/acct_123', ['id' => 'acct_123', 'object' => 'account', 'charges_enabled' => false]);
        $this->shop->forceFill(['stripe_account_id' => 'acct_123'])->save();

        $this->actingAs($this->owner);
        $box = Volt::test('dashboard.payouts');
        $box->call('check')->call('check')->call('check')->assertSee('Continue Stripe setup');

        $this->assertCount(1, $this->stripe->sent('get', '/v1/accounts/acct_123'));
    }
}
