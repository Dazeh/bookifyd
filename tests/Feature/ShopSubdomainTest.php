<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Runs the app with SHOP_DOMAIN set. Routes are registered at boot from config,
 * so the env vars must be in place before the application is created.
 */
class ShopSubdomainTest extends TestCase
{
    use RefreshDatabase;

    private const ENV = ['SHOP_DOMAIN' => 'barber.test', 'APP_URL' => 'http://barber.test'];

    private Shop $shop;

    /** Values from phpunit.xml, put back afterwards so later tests aren't affected. */
    private static array $originalEnv = [];

    public function createApplication()
    {
        foreach (self::ENV as $key => $value) {
            self::$originalEnv[$key] ??= getenv($key);
            putenv("$key=$value");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }

        return parent::createApplication();
    }

    protected function setUp(): void
    {
        parent::setUp();

        // .env's APP_URL can win over the env var once an earlier test has loaded it.
        config(['app.url' => self::ENV['APP_URL']]);

        $this->shop = Shop::factory()->create(['name' => 'Sharp Fade Barbers', 'slug' => 'sharp-fade']);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach (self::$originalEnv as $key => $value) {
            if ($value === false) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            } else {
                putenv("$key=$value");
                $_ENV[$key] = $_SERVER[$key] = $value;
            }
        }
    }

    public function test_each_shop_site_can_be_added_to_a_home_screen(): void
    {
        $this->get('http://sharp-fade.barber.test/manifest.webmanifest')->assertOk()
            ->assertJsonPath('name', 'Sharp Fade Barbers')->assertJsonPath('start_url', '/?source=app')->assertJsonCount(2, 'icons');
        $this->get('http://sharp-fade.barber.test/app-icon-192.png')->assertOk();
        $this->get('http://sharp-fade.barber.test/app-icon-50.png')->assertNotFound();
        $this->get('http://sharp-fade.barber.test/')->assertSee('manifest.webmanifest', false);
    }

    public function test_booking_url_uses_the_shop_subdomain(): void
    {
        $this->assertSame('http://sharp-fade.barber.test', $this->shop->bookingUrl());
        $this->assertSame('http://sharp-fade.barber.test?service=5', $this->shop->bookingUrl(['service' => 5]));
    }

    public function test_shop_subdomain_serves_the_shop_site(): void
    {
        $this->get('http://sharp-fade.barber.test/')
            ->assertOk()
            ->assertSee('Sharp Fade Barbers');
    }

    public function test_main_domain_still_serves_the_marketplace_home(): void
    {
        $this->get('http://barber.test/')
            ->assertOk()
            ->assertSee('Everything you need to fill your diary');
    }

    public function test_unknown_and_unpublished_subdomains_are_not_found(): void
    {
        $this->get('http://nope.barber.test/')->assertNotFound();

        $hidden = Shop::factory()->create(['slug' => 'hidden-cuts', 'is_published' => false]);
        $this->get('http://hidden-cuts.barber.test/')->assertNotFound();

        $this->actingAs($hidden->owner)->get('http://hidden-cuts.barber.test/')->assertOk()->assertSee('Preview');
    }

    public function test_the_team_can_open_my_bookings_on_their_unpublished_site(): void
    {
        $hidden = Shop::factory()->create(['slug' => 'hidden-cuts', 'is_published' => false]);

        $this->get('http://hidden-cuts.barber.test/my-bookings')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('http://hidden-cuts.barber.test/my-bookings')->assertNotFound();
        $this->actingAs($hidden->owner)->get('http://hidden-cuts.barber.test/my-bookings')->assertOk();
    }

    public function test_old_book_links_redirect_permanently_to_the_subdomain(): void
    {
        $this->get('http://barber.test/book/sharp-fade?service=5')
            ->assertStatus(301)
            ->assertRedirect('http://sharp-fade.barber.test?service=5');
    }

    public function test_main_site_pages_on_a_shop_subdomain_redirect_to_the_main_domain(): void
    {
        $this->get('http://sharp-fade.barber.test/explore?q=newry')
            ->assertRedirect('http://barber.test/explore?q=newry');

        $this->get('http://sharp-fade.barber.test/register')
            ->assertRedirect('http://barber.test/register');
    }

    public function test_shop_slugs_must_be_valid_subdomains(): void
    {
        $owner = $this->shop->owner;
        $this->actingAs($owner);

        foreach (['www', 'app', 'ab'] as $slug) {
            Volt::test('dashboard.settings')
                ->set('slug', $slug)
                ->call('saveProfile')
                ->assertHasErrors('slug');
        }

        Volt::test('dashboard.settings')
            ->set('slug', 'Fresh Cuts')   // normalised to fresh-cuts
            ->call('saveProfile')
            ->assertHasNoErrors('slug');

        $this->assertSame('fresh-cuts', $this->shop->fresh()->slug);
    }

    private function booking(Shop $shop): \App\Models\Booking
    {
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2027-01-05 08:00', 'Europe/London'));
        foreach (range(0, 6) as $dow) {
            \App\Models\WorkingHour::create(['shop_id' => $shop->id, 'day_of_week' => $dow, 'starts_at' => '09:00', 'ends_at' => '17:00']);
        }
        $barber = \App\Models\Staff::factory()->create(['shop_id' => $shop->id, 'name' => 'Jo']);
        $haircut = \App\Models\Service::factory()->create(['shop_id' => $shop->id, 'name' => 'Skin fade', 'duration_minutes' => 30, 'price' => 2000]);
        $haircut->staff()->attach($barber);

        return app(\App\Services\BookingService::class)->book($shop, $haircut, $barber,
            \Carbon\CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London'), ['name' => 'Pat', 'email' => 'pat@example.com']);
    }

    public function test_the_booking_confirmation_is_on_the_shops_own_website(): void
    {
        $booking = $this->booking($this->shop);

        $this->assertSame("http://sharp-fade.barber.test/booking/{$booking->uuid}", $booking->manageUrl());

        $this->get($booking->manageUrl())->assertOk()
            ->assertSee("You're booked in!", false)
            ->assertSee('Skin fade')
            ->assertSee('Back to Sharp Fade Barbers')
            ->assertSee('shop-site template-', false)      // the shop's own layout and template
            ->assertSee('Powered by');

        // Links in emails already sent point at the main site: they forward to the shop's site.
        $this->get("http://barber.test/booking/{$booking->uuid}")->assertRedirect($booking->manageUrl())->assertStatus(301);

        // Another shop's subdomain can't show it.
        Shop::factory()->create(['slug' => 'other-shop']);
        $this->get("http://other-shop.barber.test/booking/{$booking->uuid}")->assertNotFound();
    }

    public function test_services_have_readable_booking_links(): void
    {
        $this->shop->update(['is_published' => true]);
        $this->booking($this->shop)->delete();
        $fade = $this->shop->services()->first();

        $this->assertSame('http://sharp-fade.barber.test/book/skin-fade', $this->shop->serviceUrl($fade));

        // Opens straight on that service.
        $this->get('http://sharp-fade.barber.test/book/skin-fade')->assertOk()->assertSee('Skin fade');
        Volt::test('public.shop', ['shop' => $this->shop, 'serviceSlug' => 'skin-fade'])->assertSet('serviceId', $fade->id)->assertNotSet('step', 'services');

        // Older ?service= links still work; unknown ones just show the menu.
        $this->get('http://sharp-fade.barber.test/?service='.$fade->id)->assertOk()->assertSee('&quot;serviceId&quot;:'.$fade->id, false);
        Volt::test('public.shop', ['shop' => $this->shop, 'serviceSlug' => 'no-such-thing'])->assertSet('serviceId', null)->assertSet('step', 'services');

        // Two services with the same name get told apart by id.
        $twin = \App\Models\Service::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Skin Fade', 'price' => 2500]);
        $this->assertSame("skin-fade-{$twin->id}", $twin->urlSlug());
        $this->assertSame($twin->id, $this->shop->serviceForSlug("skin-fade-{$twin->id}")->id);

        // The old main-site address forwards to the shop's own site.
        $this->get('http://barber.test/book/sharp-fade/skin-fade')->assertRedirect('http://sharp-fade.barber.test/book/skin-fade');
    }

    public function test_a_shop_can_require_clients_to_log_in_to_book(): void
    {
        $this->booking($this->shop)->delete();
        $haircut = $this->shop->services()->first();
        $this->shop->update(['require_login' => true]);
        $bookings = \App\Models\Booking::count();

        // Signed out: picking a service goes to the shop's login, and comes back to that service.
        $this->get('http://sharp-fade.barber.test/')->assertSee("You'll be asked to log in", false);
        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $haircut->id)
            ->assertRedirect('http://sharp-fade.barber.test/login?return='.urlencode('/book/skin-fade'));

        // Booking can't be forced through without logging in.
        Volt::test('public.shop', ['shop' => $this->shop])
            ->set('serviceId', $haircut->id)->set('date', '2027-01-06')->set('time', '11:00')->set('step', 'details')
            ->set('name', 'Pat Client')->set('email', 'pat@example.com')->set('phone', '07700 900000')
            ->call('book')
            ->assertRedirectContains('/login');
        $this->assertSame($bookings, \App\Models\Booking::count());

        // Logged in: books as normal, against their account.
        $user = User::factory()->create();
        $this->actingAs($user);
        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $haircut->id)->assertNoRedirect()
            ->call('selectDate', '2027-01-06')->call('selectTime', '11:00')
            ->set('phone', '07700 900000')
            ->call('book')->assertHasNoErrors();
        $this->assertSame(1, $user->bookings()->count());
    }

    public function test_finishing_a_booking_goes_to_the_confirmation_on_the_shop_site(): void
    {
        $booking = $this->booking($this->shop);
        $booking->delete();
        $haircut = $this->shop->services()->first();

        $component = Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $haircut->id)
            ->call('selectDate', '2027-01-06')
            ->call('selectTime', '11:00')
            ->set('name', 'Pat Client')->set('email', 'pat@example.com')->set('phone', '07700 900000')
            ->call('book')
            ->assertHasNoErrors();

        $component->assertRedirect(\App\Models\Booking::latest('id')->first()->manageUrl());
    }

    public function test_clients_can_log_in_on_the_shop_site_and_see_their_bookings(): void
    {
        $booking = $this->booking($this->shop);   // booked as a guest
        $user = User::factory()->create(['email' => 'pat@example.com', 'password' => bcrypt('secret-pass')]);

        $this->get('http://sharp-fade.barber.test/')->assertSee('http://sharp-fade.barber.test/login', false);
        $this->get('http://sharp-fade.barber.test/my-bookings')->assertRedirect('http://sharp-fade.barber.test/login');
        $this->get('http://sharp-fade.barber.test/login')->assertOk()->assertSee('shop-site template-', false)->assertSee('Sharp Fade Barbers');

        Volt::test('public.shop-login', ['shop' => $this->shop])
            ->set('email', 'pat@example.com')->set('password', 'wrong')->call('login')->assertHasErrors('email')
            ->set('password', 'secret-pass')->call('login')
            ->assertRedirect('http://sharp-fade.barber.test/my-bookings');
        $this->assertAuthenticatedAs($user);

        // The guest booking isn't theirs until they open its private link while logged in.
        $this->get('http://sharp-fade.barber.test/my-bookings')->assertOk()->assertDontSee('Skin fade');
        $this->get($booking->manageUrl())->assertOk()->assertSee('All my bookings');
        $this->get('http://sharp-fade.barber.test/my-bookings')->assertOk()->assertSee('Skin fade')->assertSee($booking->manageUrl(), false);
    }

    public function test_someone_elses_booking_is_not_added_to_your_account(): void
    {
        $booking = $this->booking($this->shop);   // pat@example.com
        $other = User::factory()->create(['email' => 'sam@example.com']);

        $this->actingAs($other)->get($booking->manageUrl())->assertOk();
        $this->assertNull($booking->customer->fresh()->user_id);

        // Booking while logged in, but typing someone else's email, doesn't link their history either.
        app(\App\Services\BookingService::class)->book($this->shop, $booking->service, $booking->staff,
            \Carbon\CarbonImmutable::parse('2027-01-06 12:00', 'Europe/London'), ['name' => 'Pat', 'email' => 'pat@example.com'], $other);
        $this->assertNull($booking->customer->fresh()->user_id);
        $this->get('http://sharp-fade.barber.test/my-bookings')->assertDontSee('Skin fade');
    }

    public function test_clients_can_create_an_account_on_the_shop_site(): void
    {
        Volt::test('public.shop-login', ['shop' => $this->shop])
            ->set('creating', true)
            ->set('name', 'New Client')->set('email', 'new@example.com')
            ->set('password', 'a-good-password')->set('password_confirmation', 'a-good-password')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect('http://sharp-fade.barber.test/my-bookings');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'is_admin' => false]);
    }

    public function test_after_logging_in_you_go_back_to_where_you_were_but_only_on_this_site(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret-pass')]);

        $this->get('http://sharp-fade.barber.test/login?return=/booking/abc')->assertOk();
        Volt::test('public.shop-login', ['shop' => $this->shop])->set('return', '/booking/abc')
            ->set('email', $user->email)->set('password', 'secret-pass')->call('login')
            ->assertRedirect('http://sharp-fade.barber.test/booking/abc');

        auth()->logout();
        Volt::test('public.shop-login', ['shop' => $this->shop])->set('return', '//evil.example')
            ->set('email', $user->email)->set('password', 'secret-pass')->call('login')
            ->assertRedirect('http://sharp-fade.barber.test/my-bookings');
    }

    public function test_clients_can_cancel_from_my_bookings(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->shop->update(['cancellation_notice_hours' => 24]);
        $booking = $this->booking($this->shop);   // tomorrow 10:00, 26 hours away
        $user = User::factory()->create(['email' => 'pat@example.com']);
        $booking->customer->forceFill(['user_id' => $user->id])->save();
        $this->actingAs($user);

        Volt::test('public.shop-bookings', ['shop' => $this->shop])
            ->assertSee('Cancel booking')
            ->call('cancel', $booking->id)
            ->assertSee('booking is cancelled');

        $this->assertSame(\App\Enums\BookingStatus::Cancelled, $booking->fresh()->status);
    }

    public function test_you_cannot_cancel_someone_elses_booking_or_too_late(): void
    {
        $this->shop->update(['cancellation_notice_hours' => 24]);
        $booking = $this->booking($this->shop);
        $owner = User::factory()->create(['email' => 'pat@example.com']);
        $booking->customer->forceFill(['user_id' => $owner->id])->save();

        $this->actingAs(User::factory()->create());
        Volt::test('public.shop-bookings', ['shop' => $this->shop])->call('cancel', $booking->id)->assertNotFound();

        // Inside the 24-hour notice period: offered a phone number instead.
        $this->travelTo($booking->starts_at->copy()->subHours(5));
        $this->actingAs($owner);
        Volt::test('public.shop-bookings', ['shop' => $this->shop])
            ->assertSee('Too close to cancel online')->assertDontSee('Cancel booking')
            ->call('cancel', $booking->id)->assertForbidden();

        $this->assertTrue($booking->fresh()->isActive());
    }

    public function test_web_address_errors_are_friendly(): void
    {
        Shop::factory()->create(['slug' => 'taken-cuts', 'owner_id' => User::factory()->create()->id]);
        $this->actingAs($this->shop->owner);

        Volt::test('dashboard.settings')->set('slug', 'taken-cuts')->call('saveProfile')
            ->assertSee('Sorry, &quot;taken-cuts&quot; is already taken by another business. Try adding your town or area, like taken-cuts-belfast.', false);

        Volt::test('dashboard.settings')->set('slug', 'www')->call('saveProfile')
            ->assertSee('is reserved. Please choose a different web address.');
    }

    public function test_generated_slugs_are_dns_safe(): void
    {
        $slug = Shop::uniqueSlug(str_repeat('Very Long Barbershop Name ', 5));

        $this->assertLessThanOrEqual(50, strlen($slug));
        $this->assertMatchesRegularExpression('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $slug);
        $this->assertSame('www-2', Shop::uniqueSlug('www'));
    }

    public function test_each_shop_site_has_an_llms_txt_and_hidden_shops_do_not(): void
    {
        \App\Models\Service::factory()->for($this->shop)->create(['name' => 'Skin fade', 'price' => 2000, 'duration_minutes' => 30]);
        \App\Models\WorkingHour::create(['shop_id' => $this->shop->id, 'day_of_week' => 1, 'starts_at' => '09:00', 'ends_at' => '17:30']);

        $this->get('http://sharp-fade.barber.test/llms.txt')->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('# Sharp Fade Barbers', false)
            ->assertSee('- Monday: 09:00–17:30', false)
            ->assertSee('[Skin fade](http://sharp-fade.barber.test/book/skin-fade): £20, 30min', false);

        Shop::factory()->create(['slug' => 'hidden-cuts', 'is_published' => false]);
        $this->get('http://hidden-cuts.barber.test/llms.txt')->assertNotFound();

        // The platform's lists the shop, with a link to its own.
        $this->get('http://barber.test/llms.txt')->assertOk()
            ->assertSee('[Sharp Fade Barbers](http://sharp-fade.barber.test)', false)
            ->assertSee('http://sharp-fade.barber.test/llms.txt', false);
    }

    public function test_the_login_page_only_offers_guest_booking_when_the_shop_allows_it(): void
    {
        $this->get('http://sharp-fade.barber.test/login')->assertSee('Book as a guest');

        $this->shop->forceFill(['require_login' => true])->save();
        $this->get('http://sharp-fade.barber.test/login')->assertDontSee('Book as a guest')->assertDontSee('No account needed')
            ->assertSee('asks clients to log in to book');
    }
}
