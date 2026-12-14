<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Memberships;
use App\Support\ShopSite;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Monthly memberships (Stripe subscriptions on the shop's account), and the Google booking link guide. */
class MembershipsTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop();
        Notification::fake();
        config(['services.stripe.secret' => 'sk_test_x']);
        $this->shop->forceFill(['stripe_account_id' => 'acct_1', 'stripe_charges_enabled' => true])->save();
    }

    private function book(string $when, string $email = 'pat@example.com'): Booking
    {
        return app(BookingService::class)->book($this->shop, $this->haircut, $this->barber, CarbonImmutable::parse($when, 'Europe/London'),
            ['name' => 'Pat Client', 'email' => $email, 'phone' => '07700 900000']);
    }

    /** A paid-up member: joined today (5 Jan), renewing on the 5th of each month. */
    private function member(array $plan = []): Membership
    {
        $customer = Customer::forceCreate(['shop_id' => $this->shop->id, 'name' => 'Pat Client', 'email' => 'pat@example.com']);

        return $customer->memberships()->create([
            'shop_id' => $this->shop->id, 'name' => 'Two cuts', 'price' => 3500,
            'service_ids' => [$this->haircut->id], 'visits' => 2, 'discount_percent' => 10,
            'status' => Membership::ACTIVE, 'stripe_subscription_id' => 'sub_1',
            'current_period_start' => now(), 'current_period_end' => now()->addMonth(),
            ...$plan,
        ]);
    }

    /** A subscription as Stripe sends it (newer API versions keep the period on the item). */
    private function subscription(string $status, bool $cancelling = false, ?int $start = null, ?int $end = null): object
    {
        return json_decode(json_encode([
            'id' => 'sub_1', 'status' => $status, 'customer' => 'cus_1', 'cancel_at_period_end' => $cancelling,
            'metadata' => ['membership_id' => 1],
            'items' => ['data' => [['current_period_start' => $start ?? now()->timestamp, 'current_period_end' => $end ?? now()->addMonth()->timestamp]]],
        ]));
    }

    public function test_shops_set_up_plans_and_clients_see_them(): void
    {
        $this->actingAs($this->owner);
        Volt::test('dashboard.membership-plans')->call('edit')
            ->set('name', 'Two cuts')->set('price', '35')->call('save')->assertHasErrors('serviceIds')
            ->set('serviceIds', [(string) $this->haircut->id])->set('visits', 2)->set('discount', 10)->call('save')->assertHasNoErrors();

        $plan = MembershipPlan::sole();
        $this->assertSame(3500, $plan->price);
        $this->assertSame(['2 × Haircut a month', '10% off everything else'], $plan->benefits());
        $this->assertTrue($this->shop->fresh()->sellsMemberships());

        auth()->logout();
        Volt::test('public.memberships', ['shop' => $this->shop])->assertSee('Two cuts')->assertSee('£35')->assertSee('Log in to join')
            ->call('join', $plan->id)->assertRedirect($this->shop->loginUrl(parse_url($this->shop->membershipsUrl(), PHP_URL_PATH)));

        // The website section shows once there's one on sale.
        $site = $this->shop->fresh()->site();
        $this->assertTrue($site->hasContent(ShopSite::newSection('memberships', $this->shop)));
        $plan->update(['is_active' => false]);
        $this->assertFalse($this->shop->fresh()->site()->hasContent(ShopSite::newSection('memberships', $this->shop)));
    }

    public function test_a_new_client_can_start_joining(): void
    {
        $plan = $this->shop->membershipPlans()->create(['name' => 'Two cuts', 'price' => 3500, 'service_ids' => [$this->haircut->id], 'visits' => 2]);
        $this->mock(\App\Services\StripeService::class)->shouldReceive('createMembershipCheckout')->once()
            ->andReturn(\Stripe\Checkout\Session::constructFrom(['id' => 'cs_1', 'url' => 'https://checkout.stripe.test/cs_1']));

        $user = User::factory()->create(['name' => 'New Person', 'email' => 'New@Example.com']);
        $this->actingAs($user);
        Volt::test('public.memberships', ['shop' => $this->shop])->call('join', $plan->id)->assertRedirect('https://checkout.stripe.test/cs_1');

        $customer = Customer::sole();
        $this->assertSame([$this->shop->id, 'new@example.com', $user->id], [$customer->shop_id, $customer->email, $customer->user_id]);
        $this->assertSame(Membership::PENDING, $customer->memberships()->sole()->status);
    }

    public function test_a_membership_pays_for_covered_visits_then_takes_its_discount(): void
    {
        $membership = $this->member();

        $first = $this->book('2027-01-06 10:00');
        $this->assertSame([2000, true, $membership->id], [$first->membership_amount, $first->membership_covered, $first->membership_id]);
        $this->assertSame(0, $first->balanceDue());

        $this->book('2027-01-07 10:00');
        $third = $this->book('2027-01-08 10:00');   // both visits used this month: 10% off instead
        $this->assertSame([200, false], [$third->membership_amount, $third->membership_covered]);
        $this->assertSame(1800, $third->balanceDue());

        // Cancelling gives the visit back.
        app(BookingService::class)->cancel($first, 'customer');
        $this->assertTrue($this->book('2027-01-09 10:00')->membership_covered);

        // Next month starts again (the 5th).
        $this->assertTrue($this->book('2027-02-06 10:00')->membership_covered);
    }

    public function test_no_benefits_after_a_failed_payment_or_once_ended(): void
    {
        $membership = $this->member();
        $membership->update(['status' => Membership::PAST_DUE]);
        $this->assertSame(0, $this->book('2027-01-06 10:00')->membership_amount);

        $membership->update(['status' => Membership::ACTIVE, 'cancel_at_period_end' => true]);
        $this->assertTrue($this->book('2027-01-07 10:00')->membership_covered, 'Until the end of the paid month…');
        $this->assertSame(0, $this->book('2027-02-08 10:00')->membership_amount, '…but not after.');
    }

    public function test_stripe_keeps_memberships_up_to_date(): void
    {
        $membership = $this->member(['status' => Membership::PENDING, 'current_period_start' => null, 'current_period_end' => null]);
        $memberships = app(Memberships::class);

        $memberships->sync($membership, $this->subscription('active'));
        $membership->refresh();
        $this->assertTrue($membership->isActive());
        $this->assertSame('cus_1', $membership->stripe_customer_id);
        $this->assertSame('2027-02-05', $membership->current_period_end->format('Y-m-d'));

        $memberships->sync($membership, $this->subscription('past_due'));
        $this->assertSame('Payment failed', $membership->fresh()->statusLabel());

        $memberships->sync($membership, $this->subscription('active', cancelling: true));
        $this->assertSame('Ends 5 Feb 2027', $membership->fresh()->statusLabel());

        $memberships->sync($membership, $this->subscription('canceled'));
        $this->assertSame(Membership::CANCELLED, $membership->fresh()->status);
        $this->assertNotNull($membership->fresh()->ended_at);
        $this->assertNull(Customer::sole()->activeMembership());
    }

    public function test_members_see_their_membership_and_shops_see_it_on_the_client(): void
    {
        $membership = $this->member();
        $user = User::factory()->create(['email' => 'pat@example.com']);
        $membership->customer->update(['user_id' => $user->id]);
        $this->book('2027-01-06 10:00');

        $this->actingAs($user);
        Volt::test('public.memberships', ['shop' => $this->shop])->assertSee('Your membership')->assertSee('1 of 2 visits left this month')
            ->call('join', $this->shop->membershipPlans()->create(['name' => 'Other', 'price' => 1000, 'discount_percent' => 5])->id)
            ->assertSee('You\'re already a member');

        $this->actingAs($this->owner);
        Volt::test('dashboard.customer', ['customer' => $membership->customer])->assertSee('Two cuts')->assertSee('1 of 2 visits left this month');
    }

    public function test_settings_explain_how_to_get_a_book_button_on_google(): void
    {
        $this->actingAs($this->owner);
        $link = $this->shop->bookingUrl(['ref' => 'gbp']);
        Volt::test('dashboard.website')->set('tab', 'sharing')->assertSee('Get booked from Google')->assertSee($link);

        // A one-off tip on the dashboard home, once the site is live.
        $this->shop->update(['is_published' => true]);
        $this->get(route('dashboard'))->assertSee('Get booked from Google')->assertSee($link);

        $this->assertSame('Google listing', app(\App\Services\SiteAnalytics::class)->source(\Illuminate\Http\Request::create('/?ref=gbp')));
    }
}
