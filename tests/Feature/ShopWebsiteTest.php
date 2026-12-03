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
}
