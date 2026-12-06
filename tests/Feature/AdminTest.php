<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createShop(['name' => 'Sharp Fade Barbers', 'is_published' => true]);
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_admin' => true])->save();
    }

    /** Billing switched on, without touching Stripe (states come from the shop's columns). */
    private function billingOn(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake', 'billing.base_price' => 'price_base', 'billing.extra_barber_price' => 'price_extra']);
    }

    public function test_admin_pages_are_hidden_from_everyone_else(): void
    {
        $routes = ['admin.overview', 'admin.shops', 'admin.users'];
        foreach ($routes as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
        foreach ($routes as $route) {
            $this->actingAs($this->owner)->get(route($route))->assertNotFound();
        }
        $this->actingAs($this->owner)->get(route('admin.shops.show', $this->shop->id))->assertNotFound();
    }

    public function test_admin_can_see_every_shop_and_user(): void
    {
        $other = Shop::factory()->create(['name' => 'Other Cuts', 'owner_id' => User::factory()->create(['email' => 'other@example.com'])->id]);

        $this->actingAs($this->admin);
        $this->get(route('admin.overview'))->assertOk()->assertSee('Sharp Fade Barbers')->assertSee('Other Cuts');
        $this->get(route('admin.shops'))->assertOk()->assertSee('Sharp Fade Barbers')->assertSee('Other Cuts');
        $this->get(route('admin.shops.show', $other->id))->assertOk()->assertSee('Other Cuts')->assertSee('other@example.com');
        $this->get(route('admin.users'))->assertOk()->assertSee('other@example.com')->assertSee($this->owner->email);

        Volt::test('admin.shops')->set('search', 'other@')->assertSee('Other Cuts')->assertDontSee('Sharp Fade Barbers');
        Volt::test('admin.users')->set('search', 'other@')->assertSee('other@example.com')->assertDontSee($this->owner->email);
    }

    public function test_the_shop_list_has_quick_actions_and_exports_what_it_shows(): void
    {
        Shop::factory()->create(['name' => 'Other Cuts', 'owner_id' => User::factory()->create(['email' => 'other@example.com'])->id]);
        $this->actingAs($this->admin);

        $this->get(route('admin.shops'))->assertOk()
            ->assertSee('Log in as owner')->assertSee('Email the owner')->assertSee(route('shop.switch', $this->shop->id), false);

        $csv = Volt::test('admin.shops')->set('search', 'other@')->call('export');
        $csv->assertFileDownloaded('shops-'.now()->format('Y-m-d').'.csv');
        $this->assertDatabaseHas('activity_log', ['event' => 'admin.shops_export']);
    }

    public function test_the_admin_link_only_shows_for_admins(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard'))->assertDontSee('Platform admin');
        $this->actingAs($this->admin)->get(route('my-bookings'))->assertSee('Platform admin');
    }

    public function test_admin_can_edit_a_user(): void
    {
        $customer = User::factory()->create(['name' => 'Old Name', 'email' => 'old@example.com', 'email_verified_at' => null]);
        User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($this->owner)->get(route('admin.users.show', $customer))->assertNotFound();

        $this->actingAs($this->admin)->get(route('admin.users.show', $customer))->assertOk()->assertSee('Old Name');

        Volt::test('admin.user', ['user' => $customer])
            ->set('email', 'taken@example.com')->call('save')->assertHasErrors('email')
            ->set('name', 'New Name')->set('email', 'new@example.com')->set('phone', '07700 900123')->set('verified', true)
            ->call('save')->assertHasNoErrors();

        $customer->refresh();
        $this->assertSame('New Name', $customer->name);
        $this->assertSame('new@example.com', $customer->email);
        $this->assertSame('07700 900123', $customer->phone);
        $this->assertNotNull($customer->email_verified_at);
        $this->assertFalse($customer->is_admin);
    }

    public function test_admin_can_send_a_password_reset(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        $this->actingAs($this->admin);
        Volt::test('admin.user', ['user' => $this->owner])->call('sendPasswordReset');

        \Illuminate\Support\Facades\Notification::assertSentTo($this->owner, \Illuminate\Auth\Notifications\ResetPassword::class);
    }

    public function test_admin_grant_command(): void
    {
        $this->artisan('admin:grant', ['email' => $this->owner->email])->assertSuccessful();
        $this->assertTrue($this->owner->fresh()->is_admin);

        $this->artisan('admin:grant', ['email' => $this->owner->email, '--revoke' => true])->assertSuccessful();
        $this->assertFalse($this->owner->fresh()->is_admin);

        $this->artisan('admin:grant', ['email' => 'nobody@example.com'])->assertFailed();
    }

    public function test_is_admin_cannot_be_mass_assigned(): void
    {
        $this->actingAs($this->owner)->put(route('settings.profile'), ['is_admin' => true]);
        $this->owner->update(['is_admin' => true]);

        $this->assertFalse($this->owner->fresh()->is_admin);
    }

    public function test_suspending_takes_the_site_down_and_locks_the_dashboard(): void
    {
        $this->actingAs($this->admin);
        Volt::test('admin.shop', ['shop' => $this->shop])
            ->set('reason', 'Please call us about your account.')
            ->call('suspend');

        $shop = $this->shop->fresh();
        $this->assertSame('suspended', $shop->billingState());
        $this->assertFalse(Shop::published()->whereKey($shop->id)->exists());

        auth()->logout();
        $this->get($shop->bookingUrl())->assertStatus(503);
        $this->get(route('explore'))->assertDontSee('Sharp Fade Barbers');

        $this->actingAs($this->owner)->get(route('dashboard'))->assertRedirect(route('dashboard.billing'));
        $this->get(route('dashboard.billing'))->assertSee('Your account has been paused')->assertSee('Please call us about your account.');

        // Lifting it restores everything.
        $this->actingAs($this->admin);
        Volt::test('admin.shop', ['shop' => $shop])->call('unsuspend');
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk();
        auth()->logout();
        $this->get($shop->bookingUrl())->assertOk();
    }

    public function test_a_free_account_never_has_to_subscribe(): void
    {
        $this->billingOn();
        $this->assertSame('none', $this->shop->billingState());
        $this->assertFalse(Shop::published()->whereKey($this->shop->id)->exists());

        $this->actingAs($this->admin);
        Volt::test('admin.shop', ['shop' => $this->shop])->call('toggleExempt');

        $shop = $this->shop->fresh();
        $this->assertTrue($shop->billing_exempt);
        $this->assertSame('free', $shop->billingState());
        $this->assertTrue(Shop::published()->whereKey($shop->id)->exists());
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk();
    }

    public function test_admin_can_publish_and_unpublish(): void
    {
        $this->actingAs($this->admin);
        Volt::test('admin.shop', ['shop' => $this->shop])->call('togglePublished');
        $this->assertFalse($this->shop->fresh()->is_published);

        Volt::test('admin.shop', ['shop' => $this->shop->fresh()])->call('togglePublished');
        $this->assertTrue($this->shop->fresh()->is_published);
    }

    public function test_admin_can_open_any_shop_dashboard_even_unpaid(): void
    {
        $this->billingOn();   // shop has no subscription, so its owner would be sent to Billing

        $this->actingAs($this->admin)->post(route('shop.switch', $this->shop->id))->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertSee("You're in Sharp Fade Barbers as a platform admin", false);
    }

    public function test_state_filter_matches_each_shops_state(): void
    {
        $this->billingOn();
        $make = fn (array $attrs) => Shop::factory()->create(['owner_id' => $this->owner->id] + $attrs);

        $shops = [
            $make(['subscription_status' => 'trialing']),
            $make(['subscription_status' => 'active']),
            $make(['subscription_status' => 'past_due', 'payment_failed_at' => now()->subDays(3)]),
            $make(['subscription_status' => 'past_due', 'payment_failed_at' => now()->subDays(30)]),
            $make(['subscription_status' => 'canceled']),
            $make(['subscription_status' => 'incomplete']),
            $make(['subscription_status' => 'active', 'billing_exempt' => true]),
            $make(['subscription_status' => 'active', 'suspended_at' => now()]),
            $make(['billing_exempt' => true, 'suspended_at' => now()]),
            $this->shop,
        ];

        foreach ([true, false] as $enabled) {
            if (! $enabled) {
                config(['billing.base_price' => null]);
            }
            foreach ($shops as $shop) {
                $shop = $shop->fresh();
                foreach (array_keys(Shop::BILLING_STATES) as $state) {
                    $this->assertSame(
                        $shop->billingState() === $state,
                        Shop::inBillingState($state)->whereKey($shop->id)->exists(),
                        "Shop with status {$shop->subscription_status} in state $state (billing ".($enabled ? 'on' : 'off').')',
                    );
                }
            }
        }
    }
}
