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
            ->assertSee('Everything you need to fill your chair');
    }

    public function test_unknown_and_unpublished_subdomains_are_not_found(): void
    {
        $this->get('http://nope.barber.test/')->assertNotFound();

        $hidden = Shop::factory()->create(['slug' => 'hidden-cuts', 'is_published' => false]);
        $this->get('http://hidden-cuts.barber.test/')->assertNotFound();

        $this->actingAs($hidden->owner)->get('http://hidden-cuts.barber.test/')->assertOk()->assertSee('Preview');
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

        $this->get('http://sharp-fade.barber.test/login')
            ->assertRedirect('http://barber.test/login');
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
}
