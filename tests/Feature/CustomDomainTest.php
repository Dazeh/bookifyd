<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Services\CustomDomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Shops on their own domain. Runs the app with SHOP_DOMAIN set (routes are registered at boot
 * from config, so the env vars must be in place before the application is created).
 */
class CustomDomainTest extends TestCase
{
    use RefreshDatabase;

    private const ENV = ['SHOP_DOMAIN' => 'barber.test', 'APP_URL' => 'http://barber.test', 'CUSTOM_DOMAIN_TARGET' => 'domains.barber.test'];

    private static array $originalEnv = [];

    private Shop $shop;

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
        config(['app.url' => self::ENV['APP_URL'], 'booking.custom_domain_target' => self::ENV['CUSTOM_DOMAIN_TARGET'],
            'services.cloudflare.zone_id' => null, 'services.cloudflare.token' => null]);
        CustomDomains::forget();

        $this->shop = Shop::factory()->create(['name' => 'Sharp Fade Barbers', 'slug' => 'sharp-fade']);
    }

    protected function tearDown(): void
    {
        CustomDomains::forget();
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

    /** DNS answers for the checks, instead of real lookups. */
    private function fakeDns(array $records): void
    {
        $this->app->instance(CustomDomains::class, new class($records) extends CustomDomains
        {
            public function __construct(private array $fake) {}

            protected function records(string $host, int $type): array
            {
                return $this->fake[$host][$type] ?? [];
            }
        });
    }

    private function goLive(string $domain = 'www.sharpfade.co.uk'): void
    {
        $this->shop->forceFill(['custom_domain' => $domain, 'custom_domain_verified_at' => now()])->save();
        CustomDomains::forget();
    }

    public function test_domains_are_tidied_and_ours_are_refused(): void
    {
        $this->assertSame('www.sharpfade.co.uk', CustomDomains::normalise(' https://WWW.SharpFade.co.uk/about?x=1 '));
        $this->assertNull(CustomDomains::normalise('sharp-fade.barber.test'));
        $this->assertNull(CustomDomains::normalise('barber.test'));
        $this->assertNull(CustomDomains::normalise('not a domain'));
        $this->assertNull(CustomDomains::normalise('192.168.0.1'));
        $this->assertTrue(CustomDomains::isApex('sharpfade.co.uk'));
        $this->assertTrue(CustomDomains::isApex('sharpfade.com'));
        $this->assertFalse(CustomDomains::isApex('www.sharpfade.co.uk'));
    }

    public function test_a_live_domain_serves_the_shop_and_links_use_it(): void
    {
        $service = $this->shop->services()->create(['name' => 'Skin fade', 'duration_minutes' => 30, 'price' => 2000]);
        $service->staff()->attach(\App\Models\Staff::factory()->create(['shop_id' => $this->shop->id]));
        $this->goLive();

        $this->assertSame('https://www.sharpfade.co.uk', $this->shop->bookingUrl());
        $this->assertSame('https://www.sharpfade.co.uk/services/skin-fade', $this->shop->servicePageUrl($service));

        $this->get('https://www.sharpfade.co.uk/')
            ->assertOk()
            ->assertSee('Sharp Fade Barbers')
            ->assertSee('<link rel="canonical" href="https://www.sharpfade.co.uk"', false)
            ->assertSee('href="https://www.sharpfade.co.uk/services/skin-fade"', false)
            ->assertDontSee('sharp-fade.barber.test/services', false);

        $this->get('https://www.sharpfade.co.uk/services/skin-fade')->assertOk()->assertSee('Skin fade');

        // Main-site pages aren't served on the shop's domain.
        $this->get('https://www.sharpfade.co.uk/pricing')->assertRedirect('http://barber.test/pricing');
    }

    public function test_the_old_subdomain_forwards_to_the_domain(): void
    {
        $this->goLive();

        $this->get('http://sharp-fade.barber.test/services/skin-fade?ref=gbp')
            ->assertStatus(301)
            ->assertRedirect('https://www.sharpfade.co.uk/services/skin-fade?ref=gbp');

        // The builder's signed preview stays on the subdomain.
        $preview = $this->shop->previewUrl();
        $this->assertStringStartsWith('http://sharp-fade.barber.test', $preview);
        $this->get($preview)->assertOk();
    }

    public function test_a_domain_is_only_used_once_it_is_verified(): void
    {
        $this->shop->forceFill(['custom_domain' => 'www.sharpfade.co.uk'])->save();
        CustomDomains::forget();

        $this->assertSame('http://sharp-fade.barber.test', $this->shop->bookingUrl());
        $this->get('https://www.sharpfade.co.uk/')->assertDontSee('class="shop-site', false);
    }

    public function test_owners_add_a_domain_and_it_goes_live_once_it_points_here(): void
    {
        $this->actingAs($this->shop->owner);
        session(['current_shop_id' => $this->shop->id]);
        $this->fakeDns([]);

        Volt::test('dashboard.custom-domain')
            ->set('domain', 'sharpfade.co.uk')
            ->call('save')
            ->assertHasErrors('domain')
            ->assertSet('domain', 'www.sharpfade.co.uk')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('CNAME')
            ->assertSee('domains.barber.test');

        $this->shop->refresh();
        $this->assertSame('www.sharpfade.co.uk', $this->shop->custom_domain);
        $this->assertNull($this->shop->custom_domain_verified_at);
        $this->assertStringContainsString("can't see a CNAME record", $this->shop->custom_domain_error);

        // Pointing elsewhere: say where.
        $this->fakeDns(['www.sharpfade.co.uk' => [DNS_CNAME => [['target' => 'ghs.google.com']]]]);
        $this->artisan('domains:check')->assertSuccessful();
        $this->assertStringContainsString('points at ghs.google.com', $this->shop->fresh()->custom_domain_error);

        // Now it points here: the hourly check switches it on.
        $this->fakeDns(['www.sharpfade.co.uk' => [DNS_CNAME => [['target' => 'domains.barber.test.']]]]);
        $this->artisan('domains:check')->assertSuccessful();
        $this->assertNotNull($this->shop->fresh()->custom_domain_verified_at);
        $this->assertSame('https://www.sharpfade.co.uk', $this->shop->fresh()->bookingUrl());

        // Someone else can't take it.
        $other = Shop::factory()->create();
        $this->actingAs($other->owner);
        session(['current_shop_id' => $other->id]);
        Volt::test('dashboard.custom-domain')->set('domain', 'www.sharpfade.co.uk')->call('save')->assertHasErrors('domain');

        // Removing it puts the site back on its subdomain.
        $this->actingAs($this->shop->owner);
        session(['current_shop_id' => $this->shop->id]);
        Volt::test('dashboard.custom-domain')->call('remove');
        $this->assertNull($this->shop->fresh()->custom_domain);
        $this->assertSame('http://sharp-fade.barber.test', $this->shop->fresh()->bookingUrl());
    }

    public function test_a_flattened_record_pointing_at_our_addresses_counts(): void
    {
        $this->fakeDns([
            'domains.barber.test' => [DNS_A => [['ip' => '203.0.113.5']]],
            'www.sharpfade.co.uk' => [DNS_A => [['ip' => '203.0.113.5']]],
        ]);
        $this->shop->forceFill(['custom_domain' => 'www.sharpfade.co.uk'])->save();

        $this->assertTrue(app(CustomDomains::class)->check($this->shop));
    }
}
