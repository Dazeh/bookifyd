<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Review;
use App\Models\Shop;
use App\Services\DemoData;
use Tests\Concerns\CreatesShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Demo shops: shown to people by link, never listed or indexed. */
class DemoShopTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    public function test_demo_shops_are_not_listed_but_open_by_link(): void
    {
        Shop::factory()->create(['name' => 'Real Barbers', 'city' => 'Newry']);
        $demo = Shop::factory()->create(['name' => 'Demo Barbers', 'city' => 'Newry']);
        $demo->forceFill(['is_demo' => true])->save();

        $this->get('/')->assertOk()->assertSee('Real Barbers')->assertDontSee('Demo Barbers');
        $this->get(route('explore', ['q' => 'newry']))->assertOk()->assertSee('Real Barbers')->assertDontSee('Demo Barbers');
        $this->get('/sitemap.xml')->assertOk()->assertDontSee($demo->bookingUrl(), false);
        $this->get(route('llms'))->assertOk()->assertSee('Real Barbers')->assertDontSee('Demo Barbers');

        $this->get($demo->bookingUrl())->assertOk()->assertSee('Demo Barbers')
            ->assertSee('<meta name="robots" content="noindex"', false)
            ->assertDontSee('rel="canonical"', false);
    }

    public function test_admins_can_create_a_demo_shop_and_switch_it_back(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        Volt::test('onboarding.create-shop')->set('step', 5)->assertSee('Demo shop')
            ->set('name', 'Show Cuts')->set('demo', true)->call('create')->assertHasNoErrors();
        $shop = Shop::where('name', 'Show Cuts')->sole();
        $this->assertTrue($shop->is_demo);
        $this->assertTrue($shop->billing_exempt, 'demos are free, so the link keeps working');

        Volt::test('admin.shop', ['shop' => $shop])->call('toggleDemo');
        $this->assertFalse($shop->fresh()->is_demo);
    }

    public function test_only_admins_can_make_a_demo(): void
    {
        $this->actingAs(User::factory()->create());

        Volt::test('onboarding.create-shop')->set('step', 5)->assertDontSee('Demo shop')
            ->set('name', 'Sneaky Cuts')->set('demo', true)->call('create');
        $this->assertFalse(Shop::where('name', 'Sneaky Cuts')->sole()->is_demo);
    }

    public function test_a_demo_shop_can_be_filled_with_a_busy_year_and_emptied_again(): void
    {
        $this->createShop();
        $this->shop->forceFill(['is_demo' => true])->save();
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $real = Customer::forceCreate(['shop_id' => $this->shop->id, 'name' => 'Real Person', 'email' => 'real@example.com']);

        $this->actingAs($admin);
        Volt::test('admin.shop', ['shop' => $this->shop])->assertSee('Fill with demo data')->call('fillDemo');

        $bookings = Booking::where('shop_id', $this->shop->id)->get();
        $this->assertGreaterThan(300, $bookings->count());
        $this->assertTrue($bookings->contains(fn ($b) => $b->starts_at->isFuture()), 'some upcoming, for the calendar');
        $this->assertGreaterThan(10, Review::where('shop_id', $this->shop->id)->count());

        // Nobody is double-booked.
        $sorted = $bookings->sortBy('starts_at')->values();
        foreach ($sorted as $i => $b) {
            $next = $sorted[$i + 1] ?? null;
            $this->assertTrue(! $next || $next->staff_id !== $b->staff_id || $next->starts_at->gte($b->ends_at) || $next->starts_at->toDateString() !== $b->starts_at->toDateString());
        }

        // Made-up clients are never contacted.
        $client = Customer::where('shop_id', $this->shop->id)->where('email', 'like', '%@demo.test')->first();
        $this->assertNull($client->routeNotificationFor('mail'));
        $this->assertFalse($client->wantsFollowUps());
        $this->assertSame('real@example.com', $real->routeNotificationFor('mail'));

        // The owner's Insights and calendar have something to show.
        $this->actingAs($this->owner)->get(route('dashboard.insights'))->assertOk();
        $this->get(route('dashboard'))->assertOk();

        // Remove takes away only the made-up data.
        $this->actingAs($admin);
        Volt::test('admin.shop', ['shop' => $this->shop])->call('clearDemo');
        $this->assertSame(0, Booking::where('shop_id', $this->shop->id)->count());
        $this->assertSame(0, Review::count());
        $this->assertSame(['real@example.com'], Customer::where('shop_id', $this->shop->id)->pluck('email')->all());
    }

    public function test_real_shops_cannot_be_filled(): void
    {
        $this->createShop();
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin);
        Volt::test('admin.shop', ['shop' => $this->shop])->assertDontSee('Fill with demo data')->call('fillDemo')->assertForbidden();
        $this->assertSame(0, Booking::count());
    }

    public function test_a_new_demo_shop_starts_with_bookings(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        Volt::test('onboarding.create-shop')->set('name', 'Show Cuts')->set('demo', true)->call('create');

        $shop = Shop::where('name', 'Show Cuts')->sole();
        $this->assertTrue(app(DemoData::class)->hasDemoData($shop));
        $this->assertGreaterThan(100, Booking::where('shop_id', $shop->id)->count());
    }

    public function test_demo_shops_are_left_out_of_the_admin_figures(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        Volt::test('onboarding.create-shop')->set('name', 'Show Cuts')->set('demo', true)->call('create');
        $this->assertGreaterThan(100, Booking::count());

        $platform = app(\App\Services\InsightsService::class)->forPlatform('12m');
        $this->assertSame(0, $platform['bookings']);
        $this->assertSame(0, $platform['gmv']);
        $this->assertSame(0, $platform['newShops']);

        Volt::test('admin.overview')->assertViewHas('totalShops', 0)->assertViewHas('bookings', 0);
        $this->get(route('admin.insights'))->assertOk()->assertDontSee('Show Cuts');
        $this->get(route('admin.growth'))->assertOk();
        $this->get(route('admin.shop-health'))->assertOk()->assertDontSee('Show Cuts');

        // Still listed under Shops, with its badge.
        $this->get(route('admin.shops'))->assertSee('Show Cuts');
    }

    public function test_owner_admins_can_delete_a_demo_shop_with_its_data_and_photos(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->createShop(['is_published' => true]);
        $this->shop->forceFill(['is_demo' => true, 'billing_exempt' => true, 'logo_path' => 'logos/demo.png'])->save();
        $public = \Illuminate\Support\Facades\Storage::disk('public');
        $public->put('logos/demo.png', 'x');
        $public->put('sites/'.$this->shop->id.'/hero.jpg', 'x');
        $public->put('services/'.$this->shop->id.'/cut.jpg', 'x');
        $public->put('logos/other.png', 'x');   // another shop's: left alone
        app(DemoData::class)->fill($this->shop);
        $this->assertGreaterThan(0, Booking::where('shop_id', $this->shop->id)->count());

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        // The name has to be typed to confirm.
        Volt::test('admin.shop', ['shop' => $this->shop])->assertSee('Delete this demo shop')
            ->set('confirmName', 'Sharp')->call('deleteDemo')->assertHasErrors('confirmName');
        $this->assertNotNull($this->shop->fresh());

        Volt::test('admin.shop', ['shop' => $this->shop])
            ->set('confirmName', $this->shop->name)->call('deleteDemo')->assertRedirect(route('admin.shops'));

        $this->assertNull(Shop::find($this->shop->id));
        $this->assertSame(0, Booking::where('shop_id', $this->shop->id)->count());
        $this->assertSame(0, Customer::where('shop_id', $this->shop->id)->count());
        $this->assertNotNull($this->owner->fresh());   // the owner's login stays
        $public->assertMissing(['logos/demo.png', 'sites/'.$this->shop->id.'/hero.jpg', 'services/'.$this->shop->id.'/cut.jpg']);
        $public->assertExists('logos/other.png');
        $this->assertDatabaseHas('activity_log', ['event' => 'admin.shop_deleted', 'description' => 'Deleted the demo shop '.$this->shop->name]);
        $this->get($this->shop->bookingUrl())->assertNotFound();
    }

    public function test_real_shops_cannot_be_deleted_this_way(): void
    {
        $this->createShop();
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        Volt::test('admin.shop', ['shop' => $this->shop])->assertDontSee('Delete this demo shop')
            ->set('confirmName', $this->shop->name)->call('deleteDemo')->assertForbidden();
        $this->assertNotNull($this->shop->fresh());

        // Support admins can't delete demos either.
        $this->shop->forceFill(['is_demo' => true])->save();
        $support = User::factory()->create();
        $support->forceFill(['is_admin' => true, 'admin_role' => 'support'])->save();
        $this->actingAs($support);
        Volt::test('admin.shop', ['shop' => $this->shop])->assertDontSee('Delete this demo shop')
            ->set('confirmName', $this->shop->name)->call('deleteDemo')->assertForbidden();
        $this->assertNotNull($this->shop->fresh());
    }
}
