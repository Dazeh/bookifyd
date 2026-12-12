<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\Booking;
use App\Models\Broadcast;
use App\Models\Customer;
use App\Models\EmailLog;
use App\Models\PlatformStat;
use App\Models\Shop;
use App\Models\ShopReport;
use App\Models\User;
use App\Notifications\BookingConfirmed;
use App\Notifications\PlatformUpdate;
use App\Notifications\ShopReported;
use App\Notifications\ShopSetupNudge;
use App\Support\Health;
use App\Support\Impersonation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\Fakes\FakeStripe;
use Tests\TestCase;

class AdminToolsTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createShop(['name' => 'Sharp Fade Barbers', 'is_published' => true]);
        $this->admin = User::factory()->create(['name' => 'Ada Admin']);
        $this->admin->forceFill(['is_admin' => true])->save();
    }

    private function support(): User
    {
        $support = User::factory()->create(['name' => 'Sam Support']);
        $support->forceFill(['is_admin' => true, 'admin_role' => 'support'])->save();

        return $support;
    }

    private function booking(): Booking
    {
        $customer = new Customer(['name' => 'Pat Client', 'email' => 'pat@example.com', 'phone' => '07700 900123']);
        $customer->shop_id = $this->shop->id;
        $customer->save();
        $s = CarbonImmutable::parse('2027-01-07 10:00', 'Europe/London')->utc();

        return Booking::create([
            'shop_id' => $this->shop->id, 'customer_id' => $customer->id, 'staff_id' => $this->barber->id, 'service_id' => $this->haircut->id,
            'starts_at' => $s, 'ends_at' => $s->addMinutes(30), 'status' => \App\Enums\BookingStatus::Confirmed, 'price' => 2000,
        ]);
    }

    /* ------------------------------------------------------------ pages and roles */

    public function test_every_admin_page_opens(): void
    {
        $this->booking();
        $this->actingAs($this->admin);

        foreach (['admin.growth', 'admin.shop-health', 'admin.review', 'admin.bookings', 'admin.emails', 'admin.activity', 'admin.system',
            'admin.settings', 'admin.announcements', 'admin.broadcasts', 'admin.overview', 'admin.pricing'] as $route) {
            $this->get(route($route))->assertOk();
        }

        $this->get(route('admin.shop-health', ['tab' => 'stripe']))->assertOk();
        $this->get(route('admin.shop-health', ['tab' => 'quality']))->assertOk()->assertSee('Sharp Fade Barbers')->assertSee('No logo');
        $this->get(route('admin.review', ['tab' => 'websites']))->assertOk()->assertSee('Sharp Fade Barbers')->assertSee('Never reviewed');
        $this->get(route('admin.bookings', ['search' => 'pat@example']))->assertOk()->assertSee('Pat Client');
        $this->get(route('admin.shops.show', $this->shop->id))->assertOk()->assertSee('Timeline')->assertSee('Signed up as Sharp Fade Barbers')->assertSee('Log in as owner');
        $this->get(route('admin.users.show', $this->owner))->assertOk()->assertSee('Download their data')->assertSee('Notes');
    }

    public function test_support_admins_cannot_change_prices_settings_or_money(): void
    {
        $this->actingAs($this->support());

        $this->get(route('admin.overview'))->assertOk()->assertSee('Support admin')->assertDontSee('Plans &amp; pricing', false);
        $this->get(route('admin.shops.show', $this->shop->id))->assertOk()->assertSee('Owner admins only');
        foreach (['admin.pricing', 'admin.settings', 'admin.announcements', 'admin.broadcasts'] as $route) {
            $this->get(route($route))->assertForbidden();
        }

        Volt::test('admin.shop', ['shop' => $this->shop])->call('toggleExempt')->assertForbidden();
        Volt::test('admin.user', ['user' => $this->owner])->call('exportData')->assertForbidden();
        $this->assertFalse($this->shop->fresh()->billing_exempt);

        // Can still help: log in as people, see their emails and add notes.
        $this->get(route('admin.users.show', $this->owner))->assertSee('Log in as');
    }

    public function test_owner_admins_can_make_another_admin_support(): void
    {
        $other = User::factory()->create();
        $other->forceFill(['is_admin' => true])->save();

        $this->actingAs($this->admin);
        Volt::test('admin.user', ['user' => $other])->set('role', 'support')->call('saveRole');
        $this->assertSame('support', $other->fresh()->admin_role);
        $this->assertFalse($other->fresh()->isAdminOwner());

        // Not their own role.
        Volt::test('admin.user', ['user' => $this->admin])->set('role', 'support')->call('saveRole')->assertForbidden();

        $this->artisan('admin:grant', ['email' => $this->owner->email, '--role' => 'support'])->assertSuccessful();
        $this->assertSame('support', $this->owner->fresh()->admin_role);
    }

    /* ------------------------------------------------------------ impersonation */

    public function test_admins_can_log_in_as_a_user_and_come_back(): void
    {
        $this->actingAs($this->admin)->post(route('admin.impersonate', $this->owner))->assertRedirect(route('dashboard'));

        $this->assertSame($this->owner->id, auth()->id());
        $this->assertTrue(Impersonation::active());
        $this->get(route('my-bookings'))->assertOk()->assertSee('Viewing as '.$this->owner->name)->assertSee('Stop and go back to admin');

        // Blocked while impersonating.
        $this->get(route('settings.password'))->assertForbidden();
        $this->get(route('dashboard.billing.portal'))->assertForbidden();
        $this->get(route('dashboard.stripe.connect'))->assertForbidden();
        $this->get(route('admin.overview'))->assertNotFound();

        // What they do is logged under the admin.
        Volt::test('dashboard.settings')->set('name', 'Sharper Fade')->call('saveProfile');
        $entry = ActivityLog::where('event', 'shop.settings')->latest('id')->first();
        $this->assertSame($this->admin->id, $entry->actor_id);
        $this->assertTrue($entry->by_admin);

        $this->post(route('impersonate.stop'))->assertRedirect(route('admin.users.show', $this->owner));
        $this->assertSame($this->admin->id, auth()->id());
        $this->assertFalse(Impersonation::active());
        $this->assertDatabaseHas('activity_log', ['event' => 'admin.impersonated', 'actor_id' => $this->admin->id, 'user_id' => $this->owner->id]);
    }

    public function test_admins_cannot_be_impersonated_and_others_cannot_impersonate(): void
    {
        $other = User::factory()->create();
        $other->forceFill(['is_admin' => true])->save();

        $this->actingAs($this->admin)->post(route('admin.impersonate', $other))->assertForbidden();
        $this->actingAs($this->owner)->post(route('admin.impersonate', $this->admin))->assertNotFound();
    }

    /* ------------------------------------------------------------ timeline, notes and audit */

    public function test_the_shop_timeline_and_audit_log_record_changes(): void
    {
        $this->actingAs($this->admin);
        Volt::test('admin.shop', ['shop' => $this->shop])->set('reason', 'Complaints')->call('suspend');
        $this->shop->forceFill(['subscription_status' => 'trialing', 'trial_ends_at' => now()->addDays(14)])->save();   // e.g. from Stripe

        $events = ActivityLog::where('shop_id', $this->shop->id)->pluck('event')->all();
        $this->assertContains('shop.created', $events);
        $this->assertContains('shop.suspended', $events);
        $this->assertContains('billing.trialing', $events);

        $this->assertTrue(ActivityLog::where('event', 'shop.suspended')->first()->by_admin);
        $this->get(route('admin.activity'))->assertSee('Suspended: Complaints')->assertSee('Ada Admin (admin)');
        $this->get(route('admin.shops.show', $this->shop->id))->assertSee('Started a free trial');
    }

    public function test_admins_keep_private_notes(): void
    {
        $this->actingAs($this->admin);
        Volt::test('admin.notes', ['shopId' => $this->shop->id])->set('body', 'Promised a free month')->call('add')->assertSee('Promised a free month');

        $this->get(route('admin.shops.show', $this->shop->id))->assertSee('Promised a free month');
        $this->actingAs($this->owner)->get(route('dashboard'))->assertDontSee('Promised a free month');
    }

    /* ------------------------------------------------------------ email log */

    public function test_sent_emails_are_logged_and_can_be_resent(): void
    {
        $booking = $this->booking();
        $booking->customer->notify(new BookingConfirmed($booking));

        $entry = EmailLog::sole();
        $this->assertSame('sent', $entry->status);
        $this->assertSame('pat@example.com', $entry->to);
        $this->assertSame($booking->id, $entry->booking_id);
        $this->assertSame($this->shop->id, $entry->shop_id);
        $this->assertStringContainsString('Booking confirmed', $entry->subject);
        $this->assertTrue($entry->canResend());

        $this->actingAs($this->admin);
        $this->get(route('admin.emails'))->assertSee('pat@example.com')->assertSee('Booking confirmed');
        Volt::test('admin.emails')->call('resend', $entry->id);
        $this->assertSame(2, EmailLog::count());
        $this->assertDatabaseHas('activity_log', ['event' => 'admin.resent_email']);

        // Admin booking lookup can resend the confirmation too.
        Volt::test('admin.bookings')->set('search', $booking->reference)->assertSee('Pat Client')->call('resendConfirmation', $booking->id);
        $this->assertSame(3, EmailLog::count());
    }

    public function test_password_reset_emails_are_logged_without_their_link(): void
    {
        $this->owner->sendPasswordResetNotification('secret-token');

        $entry = EmailLog::sole();
        $this->assertNull($entry->payload);
        $this->assertFalse($entry->canResend());
    }

    /* ------------------------------------------------------------ reports and review */

    public function test_visitors_can_report_a_business_and_admins_resolve_it(): void
    {
        Notification::fake();
        $this->get($this->shop->bookingUrl())->assertSee(route('shop.report', $this->shop), false);

        Volt::test('public.report-shop', ['shop' => $this->shop])
            ->set('reason', 'scam')->set('details', 'They took a deposit and the address is a car park.')->set('email', 'me@example.com')
            ->call('send')->assertSet('sent', true)->assertSee("we've got your report");

        $report = ShopReport::sole();
        Notification::assertSentTo($this->admin, ShopReported::class);
        $this->assertSame('open', $report->status);

        // Bots filling the hidden field are thanked but ignored.
        Volt::test('public.report-shop', ['shop' => $this->shop])
            ->set('reason', 'other')->set('details', 'Buy cheap watches now please')->set('website', 'spam.example')->call('send')->assertSet('sent', true);
        $this->assertSame(1, ShopReport::count());

        $this->actingAs($this->admin);
        $this->get(route('admin.review'))->assertSee('Scam or fraud')->assertSee('car park');
        Volt::test('admin.review')->call('startResolving', $report->id)->set('resolution', 'Called them: genuine.')->call('resolve');
        $this->assertSame('resolved', $report->fresh()->status);

        // Websites: marking reviewed takes it off the list until it's published again.
        Volt::test('admin.review')->set('tab', 'websites')->assertSee('Sharp Fade Barbers')->call('markReviewed', $this->shop->id)->assertDontSee('Never reviewed');
        $this->assertNotNull($this->shop->fresh()->site_reviewed_at);
    }

    /* ------------------------------------------------------------ communicating */

    public function test_announcements_show_in_the_dashboards_they_are_for(): void
    {
        $this->actingAs($this->admin);
        Volt::test('admin.announcements')->call('create')->set('title', 'New: website analytics')->set('audience', 'owners')->call('save');
        Announcement::create(['title' => 'Old news', 'ends_at' => now()->subDay()]);
        Announcement::create(['title' => 'Trial tip', 'audience' => 'trialing']);

        $this->actingAs($this->owner)->get(route('dashboard'))->assertSee('New: website analytics')->assertDontSee('Old news')->assertDontSee('Trial tip');

        $staffUser = User::factory()->create();
        $this->barber->update(['user_id' => $staffUser->id]);
        $this->actingAs($staffUser)->get(route('dashboard'))->assertDontSee('New: website analytics');
    }

    public function test_emailing_owners_skips_people_who_unsubscribed(): void
    {
        Notification::fake();
        $unsubscribed = Shop::factory()->create(['owner_id' => User::factory()->create(['email_opt_out_at' => now()])->id]);
        $unsubscribed->owner->forceFill(['email_opt_out_at' => now()])->save();

        $this->actingAs($this->admin);
        Volt::test('admin.broadcasts')->assertSee('1 owner')
            ->set('subject', 'Big news')->set('body', "Hello!\n\n- One\n- Two")->call('send');

        Notification::assertSentTo($this->owner, PlatformUpdate::class);
        Notification::assertNotSentTo($unsubscribed->owner, PlatformUpdate::class);
        $this->assertSame(1, Broadcast::sole()->recipients);
    }

    public function test_update_emails_have_a_working_unsubscribe_link(): void
    {
        $broadcast = Broadcast::create(['subject' => 'News', 'body' => "**Bold** <script>x</script>\n\n- One", 'audience' => 'all']);
        $html = (string) (new PlatformUpdate($broadcast))->toMail($this->owner)->render();
        $this->assertStringContainsString('>Bold</strong>', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('Unsubscribe from updates', $html);

        $this->get(route('email.unsubscribe', ['user' => $this->owner->id]))->assertForbidden();   // unsigned
        $this->get(URL::signedRoute('email.unsubscribe', ['user' => $this->owner->id]))->assertOk()->assertSee("You're getting updates");
        $this->post(URL::signedRoute('email.unsubscribe.update', ['user' => $this->owner->id]), ['resubscribe' => 0])->assertOk()->assertSee("You're unsubscribed");
        $this->assertNotNull($this->owner->fresh()->email_opt_out_at);
    }

    /* ------------------------------------------------------------ settings and automation */

    public function test_new_business_sign_ups_can_be_paused(): void
    {
        $this->actingAs($this->admin);
        Volt::test('admin.settings')->set('signupsOpen', false)->call('save');
        $this->assertFalse(config('platform.signups_open'));
        $this->assertDatabaseHas('activity_log', ['event' => 'admin.settings']);

        $newcomer = User::factory()->create();
        $this->actingAs($newcomer)->get(route('shop.create'))->assertOk()->assertSee("We're not taking new businesses right now", false);
        Volt::test('onboarding.create-shop')->set('name', 'Sneaky Cuts')->call('create')->assertForbidden();
        $this->assertFalse(Shop::where('name', 'Sneaky Cuts')->exists());
    }

    public function test_unfinished_shops_get_one_reminder_when_switched_on(): void
    {
        Notification::fake();
        $stuck = Shop::factory()->create(['is_published' => false, 'created_at' => now()->subDays(5)]);

        $this->artisan('shops:nudge')->expectsOutputToContain('switched off');
        Notification::assertNothingSent();

        config(['platform.nudges' => true]);
        $this->artisan('shops:nudge')->assertSuccessful();
        Notification::assertSentTo($stuck->owner, ShopSetupNudge::class);
        Notification::assertNotSentTo($this->owner, ShopSetupNudge::class);   // published
        $this->assertNotNull($stuck->fresh()->nudged_at);

        $this->artisan('shops:nudge');
        Notification::assertSentToTimes($stuck->owner, ShopSetupNudge::class, 1);
    }

    public function test_the_nightly_snapshot_builds_revenue_history(): void
    {
        EmailLog::create(['to' => 'old@example.com', 'notification' => 'X', 'status' => 'sent', 'created_at' => now()->subDays(100)]);

        $this->artisan('platform:snapshot')->assertSuccessful();

        $this->assertSame(1, PlatformStat::count());
        $this->assertSame(0, EmailLog::count());
        $this->actingAs($this->admin)->get(route('admin.growth'))->assertOk()->assertSee('Sign-up funnel')->assertSee('Created a shop');
    }

    public function test_system_health_shows_the_scheduler_and_webhooks(): void
    {
        $this->actingAs($this->admin)->get(route('admin.system'))->assertSee('Not running')->assertSee('cron job');

        Health::mark('scheduler');
        Health::mark('webhook:platform', ['type' => 'invoice.paid']);
        $this->get(route('admin.system'))->assertSee('Running')->assertSee('invoice.paid')->assertDontSee("The cron job isn't running");
    }

    /* ------------------------------------------------------------ data requests */

    public function test_owner_admins_can_export_and_delete_a_users_data(): void
    {
        $client = User::factory()->create(['email' => 'client@example.com']);
        $booking = $this->booking();
        $booking->customer->update(['user_id' => $client->id]);

        $this->actingAs($this->admin);
        $export = Volt::test('admin.user', ['user' => $client])->call('exportData');
        $export->assertFileDownloaded('data-client-at-examplecom-'.now()->format('Y-m-d').'.json');

        // Shop owners have to close their shop first.
        Volt::test('admin.user', ['user' => $this->owner])->set('confirmEmail', $this->owner->email)->call('deleteAccount')->assertHasErrors('confirmEmail');

        Volt::test('admin.user', ['user' => $client])->set('confirmEmail', 'wrong@example.com')->call('deleteAccount')->assertHasErrors('confirmEmail');
        Volt::test('admin.user', ['user' => $client])->set('confirmEmail', 'client@example.com')->call('deleteAccount')->assertRedirect(route('admin.users'));

        $this->assertNull(User::find($client->id));
        $this->assertNotNull($booking->fresh());   // stays with the business
        $this->assertDatabaseHas('activity_log', ['event' => 'admin.user_deleted']);
    }

    /* ------------------------------------------------------------ billing goodwill */

    public function test_owner_admins_can_extend_a_trial_and_give_or_remove_a_discount(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake', 'billing.base_price' => 'price_base', 'billing.extra_barber_price' => 'price_extra']);
        $sub = fn (array $extra = []) => array_replace([
            'id' => 'sub_123', 'object' => 'subscription', 'customer' => 'cus_123', 'status' => 'trialing', 'trial_end' => now()->addDays(3)->timestamp,
            'metadata' => ['shop_id' => (string) $this->shop->id],
            'items' => ['object' => 'list', 'data' => [['id' => 'si_base', 'object' => 'subscription_item', 'quantity' => 1, 'current_period_end' => now()->addDays(3)->timestamp,
                'price' => ['id' => 'price_base', 'object' => 'price', 'unit_amount' => 2900, 'metadata' => ['role' => 'base']]]]],
        ], $extra);

        $coupons = [];
        $stripe = FakeStripe::install()
            ->on('get', '/v1/prices/price_base', ['id' => 'price_base', 'object' => 'price', 'unit_amount' => 2900, 'currency' => 'gbp'])
            ->on('get', '/v1/prices/price_extra', ['id' => 'price_extra', 'object' => 'price', 'unit_amount' => 1000, 'currency' => 'gbp'])
            ->on('post', '/v1/subscriptions/sub_123', function ($params) use ($sub, &$coupons) {
                if (isset($params['trial_end'])) {
                    return $sub(['trial_end' => $params['trial_end']]);
                }
                $coupon = $params['discounts'] ? end($coupons) : null;

                return $sub(['discounts' => $coupon ? [['id' => 'di_1', 'object' => 'discount', 'end' => $coupon['duration_in_months'] ?? null ? now()->addMonths($coupon['duration_in_months'])->timestamp : null,
                    'source' => ['type' => 'coupon', 'coupon' => ['object' => 'coupon', 'percent_off' => $coupon['percent_off'] ?? null, 'amount_off' => $coupon['amount_off'] ?? null,
                        'currency' => $coupon['currency'] ?? null, 'duration' => $coupon['duration'], 'duration_in_months' => $coupon['duration_in_months'] ?? null]]]] : []]);
            })
            ->on('post', '/v1/coupons', function ($params) use (&$coupons) {
                $coupons[] = $params;

                return ['id' => 'coupon_'.count($coupons), 'object' => 'coupon'];
            });

        try {
            $this->shop->forceFill(['billing_customer_id' => 'cus_123', 'subscription_id' => 'sub_123', 'subscription_status' => 'trialing', 'trial_ends_at' => now()->addDays(3)])->save();
            $this->actingAs($this->admin);

            $until = now()->addDays(30)->toDateString();
            Volt::test('admin.shop', ['shop' => $this->shop])->set('trialUntil', $until)->call('extendTrial')->assertHasNoErrors();
            $this->assertSame($until, $this->shop->fresh()->trial_ends_at->toDateString());
            $this->assertSame('none', $stripe->sent('post', '/v1/subscriptions/sub_123')[0]['proration_behavior']);

            // Free for 3 months.
            Volt::test('admin.shop', ['shop' => $this->shop])->set('discountValue', '100')->set('discountMonths', '3')->call('giveDiscount')->assertHasNoErrors();
            $this->assertSame(100, $coupons[0]['percent_off']);
            $this->assertSame('repeating', $coupons[0]['duration']);
            $this->assertSame(3, $coupons[0]['duration_in_months']);
            $this->assertSame([['coupon' => 'coupon_1']], $stripe->sent('post', '/v1/subscriptions/sub_123')[1]['discounts']);
            $this->assertSame('Free for 3 months', $this->shop->fresh()->discount_label);
            $this->assertDatabaseHas('activity_log', ['event' => 'admin.discount', 'description' => 'Gave a discount: Free for 3 months']);

            // £10 off for good replaces it, and shows on the page.
            Volt::test('admin.shop', ['shop' => $this->shop])->set('discountType', 'amount')->set('discountValue', '10')->set('discountMonths', 'forever')->call('giveDiscount')->assertHasNoErrors();
            $this->assertSame(1000, $coupons[1]['amount_off']);
            $this->assertSame('gbp', $coupons[1]['currency']);
            $this->assertSame('forever', $coupons[1]['duration']);
            $this->assertArrayNotHasKey('duration_in_months', $coupons[1]);
            $this->assertSame('£10 off forever', $this->shop->fresh()->discount_label);
            $this->assertNull($this->shop->fresh()->discount_ends_at);
            Volt::test('admin.shop', ['shop' => $this->shop->fresh()])->assertSee('£10 off forever')->assertSee('Remove discount');

            // Bad values are refused before Stripe hears about them.
            Volt::test('admin.shop', ['shop' => $this->shop])->set('discountValue', '120')->call('giveDiscount')->assertHasErrors('discountValue');
            $this->assertCount(2, $coupons);

            // Removing it.
            Volt::test('admin.shop', ['shop' => $this->shop->fresh()])->call('removeDiscount');
            $this->assertSame('', $stripe->sent('post', '/v1/subscriptions/sub_123')[3]['discounts']);
            $this->assertNull($this->shop->fresh()->discount_label);
            $this->assertDatabaseHas('activity_log', ['event' => 'admin.discount_removed']);
            $this->assertDatabaseHas('activity_log', ['event' => 'billing.trial_changed']);
        } finally {
            FakeStripe::uninstall();
        }
    }

    public function test_cancellation_reasons_are_kept_from_stripe(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);
        $this->shop->forceFill(['billing_customer_id' => 'cus_123', 'subscription_id' => 'sub_123', 'subscription_status' => 'active'])->save();

        app(\App\Services\BillingService::class)->syncSubscription(\Stripe\Subscription::constructFrom([
            'id' => 'sub_123', 'object' => 'subscription', 'customer' => 'cus_123', 'status' => 'canceled', 'trial_end' => null,
            'canceled_at' => now()->timestamp, 'cancellation_details' => ['feedback' => 'too_expensive', 'comment' => 'Money is tight'],
            'metadata' => ['shop_id' => (string) $this->shop->id], 'items' => ['object' => 'list', 'data' => []],
        ]));

        $shop = $this->shop->fresh();
        $this->assertSame('too_expensive', $shop->cancel_reason);
        $this->assertSame('Money is tight', $shop->cancel_comment);
        $this->assertDatabaseHas('activity_log', ['shop_id' => $shop->id, 'event' => 'billing.canceled']);

        config(['billing.base_price' => 'price_base', 'billing.extra_barber_price' => 'price_extra']);
        $this->actingAs($this->admin)->get(route('admin.shops.show', $shop->id))->assertSee('Too expensive')->assertSee('Money is tight');
    }
}
