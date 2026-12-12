<?php

namespace Tests\Feature;

use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

class ShopWebsiteTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop([
            'name' => 'Sharp Fade Barbers',
            'tagline' => 'Fades done right',
            'description' => 'Family-run since 2015.',
            'address_line1' => '12 High Street',
            'city' => 'Belfast',
            'instagram_url' => 'https://instagram.com/sharpfade',
        ]);
        $this->barber->update(['title' => 'Senior Barber', 'bio' => 'Twenty years behind the chair.']);
    }

    public function test_shop_site_is_branded_as_the_shops_own_website(): void
    {
        $this->get($this->shop->bookingUrl())
            ->assertOk()
            ->assertSee('<title>Sharp Fade Barbers – Fades done right</title>', false)
            ->assertSee('Fades done right')
            ->assertSee('Family-run since 2015.')
            ->assertSee('Haircut')
            ->assertSeeInOrder(['Meet the team', 'Jo', 'Senior Barber', 'Twenty years behind the chair.'])
            ->assertSee('Opening hours')
            ->assertSee('https://instagram.com/sharpfade')
            ->assertSee('https://www.google.com/maps/search/', false)
            ->assertSeeInOrder(['&copy; '.date('Y').' Sharp Fade Barbers', 'Powered by', config('app.name')], false)
            // The platform's own navigation doesn't appear on a shop's site.
            ->assertDontSee('Find a barber')
            ->assertDontSee('List your business');
    }

    public function test_shop_site_uses_the_brand_colour(): void
    {
        $this->shop->update(['brand_color' => '#fde047']); // light yellow → dark text on buttons

        $this->get($this->shop->bookingUrl())
            ->assertSee('--brand: #fde047; --brand-fg: #000000;', false);

        $this->shop->update(['brand_color' => '#1e3a8a']); // navy → white text

        $this->get($this->shop->bookingUrl())
            ->assertSee('--brand: #1e3a8a; --brand-fg: #ffffff;', false);
    }

    public function test_shop_site_falls_back_gracefully_without_branding(): void
    {
        $this->shop->update(['tagline' => null, 'description' => null, 'brand_color' => null, 'instagram_url' => null]);

        $this->get($this->shop->bookingUrl())
            ->assertOk()
            ->assertSee('<title>Sharp Fade Barbers – Book online</title>', false)
            ->assertSee('--brand: '.Shop::DEFAULT_BRAND_COLOR, false)
            ->assertDontSee('About us')
            ->assertSee('Powered by');
    }

    public function test_choosing_a_service_moves_into_the_booking_steps(): void
    {
        Volt::test('public.shop', ['shop' => $this->shop])
            ->assertSee('Meet the team')
            ->call('selectService', $this->haircut->id)
            ->assertSet('step', 'time')
            ->assertSee('Book an appointment')
            ->assertDontSee('Meet the team')
            ->call('back')
            ->assertSet('step', 'services')
            ->assertSee('Meet the team');
    }

    public function test_owner_can_set_their_tagline_and_social_links(): void
    {
        $this->actingAs($this->owner);

        Volt::test('dashboard.settings')
            ->set('tagline', 'Sharp cuts, sharper chat')
            ->set('facebook_url', 'https://facebook.com/sharpfade')
            ->call('saveWebsite')
            ->assertHasNoErrors();

        $shop = $this->shop->fresh();
        $this->assertSame('Sharp cuts, sharper chat', $shop->tagline);
        $this->assertSame('https://facebook.com/sharpfade', $shop->facebook_url);
    }

    public function test_a_non_image_photo_shows_an_error_instead_of_breaking_the_page(): void
    {
        $this->actingAs($this->owner);

        Volt::test('dashboard.settings')
            ->upload('logo', [UploadedFile::fake()->create('menu.pdf', 50, 'application/pdf')])
            ->assertHasErrors('logo')
            ->assertOk();

        $builder = Volt::test('dashboard.website');
        $hero = collect($builder->get('site')['sections'])->firstWhere('type', 'hero')['id'];
        $builder->call('edit', $hero)
            ->upload('heroUpload', [UploadedFile::fake()->create('menu.pdf', 50, 'application/pdf')])
            ->assertHasErrors('heroUpload')
            ->assertOk();
    }

    public function test_social_links_must_be_https_urls(): void
    {
        $this->actingAs($this->owner);

        Volt::test('dashboard.settings')
            ->set('instagram_url', 'instagram.com/sharpfade')
            ->set('tiktok_url', 'javascript:alert(1)')
            ->call('saveWebsite')
            ->assertHasErrors(['instagram_url', 'tiktok_url']);
    }

    public function test_the_header_can_show_the_next_free_time(): void
    {
        $turnOn = function (bool $on) {
            $site = $this->shop->site()->toArray();
            foreach ($site['sections'] as &$section) {
                if ($section['type'] === 'hero') {
                    $section['settings']['next_free'] = $on;
                }
            }
            $this->shop->update(['site' => $site]);
            \Illuminate\Support\Facades\Cache::flush();
        };

        // Off unless the owner turns it on.
        $this->get($this->shop->bookingUrl())->assertOk()->assertDontSee('Next free:');

        // It's 08:00 on Tuesday and the shop opens at 09:00.
        $turnOn(true);
        $this->get($this->shop->bookingUrl())->assertOk()->assertSee('Next free: today, 09:00');

        // After closing: tomorrow's first time.
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2027-01-05 17:30', 'Europe/London'));
        \Illuminate\Support\Facades\Cache::flush();
        $this->get($this->shop->bookingUrl())->assertSee('Next free: tomorrow, 09:00');

        // Nothing bookable at all: no chip.
        $this->shop->services()->update(['is_active' => false]);
        \Illuminate\Support\Facades\Cache::flush();
        $this->get($this->shop->bookingUrl())->assertDontSee('Next free:');
    }

    public function test_the_small_line_above_the_banner_heading_can_be_changed_or_hidden(): void
    {
        $this->shop->update(['business_type' => 'beauty', 'city' => 'Cookstown']);
        $hero = function (array $settings) {
            $site = $this->shop->site()->toArray();
            foreach ($site['sections'] as &$section) {
                if ($section['type'] === 'hero') {
                    $section['settings'] = $settings + $section['settings'];
                }
            }
            $this->shop->update(['site' => $site]);
        };

        $default = $this->shop->fresh()->typeName().' · Cookstown';   // e.g. "Beauty · Cookstown"
        $this->get($this->shop->bookingUrl())->assertOk()->assertSee($default);

        $hero(['eyebrow' => 'Wigs & bridal hair']);
        $this->get($this->shop->bookingUrl())->assertSee('Wigs &amp; bridal hair', false)->assertDontSee($default);

        $hero(['eyebrow_show' => false]);
        $this->get($this->shop->bookingUrl())->assertDontSee('Wigs &amp; bridal hair', false)->assertDontSee($default);
    }

    public function test_the_services_list_can_show_each_services_next_free_time(): void
    {
        $turnOn = function (bool $on) {
            $site = $this->shop->site()->toArray();
            foreach ($site['sections'] as &$section) {
                if ($section['type'] === 'services') {
                    $section['settings']['next_free'] = $on;
                }
            }
            $this->shop->update(['site' => $site]);
            \Illuminate\Support\Facades\Cache::flush();
        };

        // Off unless the owner turns it on.
        $this->get($this->shop->bookingUrl())->assertOk()->assertDontSee('Next free:');

        // It's 08:00 on Tuesday and the shop opens at 09:00.
        $turnOn(true);
        $this->get($this->shop->bookingUrl())->assertOk()->assertSee('Next free: today, 09:00');

        // A service with nothing free soon shows no label.
        $this->shop->services()->update(['is_active' => false]);
        \Illuminate\Support\Facades\Cache::flush();
        $this->get($this->shop->bookingUrl())->assertDontSee('Next free:');
    }

    public function test_the_star_rating_line_can_be_hidden(): void
    {
        app(\App\Services\DemoData::class)->fill($this->shop);
        $site = $this->shop->site()->toArray();
        $this->assertContains('reviews', array_column($site['sections'], 'type'), 'the starter site has a reviews section');

        $this->get($this->shop->bookingUrl())->assertOk()->assertSee('by clients who booked')->assertSee('AggregateRating');

        foreach ($site['sections'] as &$section) {
            if ($section['type'] === 'reviews') {
                $section['settings']['show_rating'] = false;
            }
        }
        $this->shop->update(['site' => $site]);

        $this->get($this->shop->bookingUrl())->assertOk()
            ->assertDontSee('by clients who booked')
            ->assertSee('Verified visit')   // the reviews themselves still show
            ->assertDontSee('AggregateRating');
    }
}
