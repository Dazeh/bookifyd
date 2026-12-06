<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ShopSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

class WebsiteBuilderTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop(['name' => 'Sharp Fade Barbers', 'description' => 'Family-run since 2015.']);
        $this->actingAs($this->owner);
    }

    private function sectionId(array $site, string $type): string
    {
        return collect($site['sections'])->firstWhere('type', $type)['id'];
    }

    private function types(array $site): array
    {
        return array_column($site['sections'], 'type');
    }

    public function test_a_shop_starts_with_the_default_templates_sections(): void
    {
        $site = $this->shop->site();

        $this->assertSame('modern', $site->template);
        $this->assertSame(ShopSite::TEMPLATES['modern']['sections'], $this->types($site->toArray()));
    }

    public function test_builder_page_loads_for_managers_only(): void
    {
        $this->get(route('dashboard.website'))->assertOk()->assertSee('Add a section');

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get(route('dashboard.website'))->assertRedirect();
    }

    public function test_edits_go_to_the_draft_and_only_go_live_when_published(): void
    {
        $builder = Volt::test('dashboard.website');
        $about = collect($builder->get('site')['sections'])->search(fn ($s) => $s['type'] === 'about');

        $builder->set("site.sections.$about.settings.heading", 'Our story');

        // Visitors still see the old page; the owner's preview shows the draft.
        $this->get($this->shop->bookingUrl())->assertDontSee('Our story');
        $this->get($this->shop->previewUrl())->assertSee('Our story');
        $this->assertTrue($this->shop->fresh()->hasUnpublishedSiteChanges());

        $builder->call('publish');

        $this->get($this->shop->bookingUrl())->assertSee('Our story');
        $this->assertFalse($this->shop->fresh()->hasUnpublishedSiteChanges());
    }

    public function test_the_section_picker_shows_each_section_and_closes_once_one_is_added(): void
    {
        Volt::test('dashboard.website')
            ->set('showAdd', true)
            ->assertSee('Before & after')->assertSee('Questions & answers')->assertSee('On your site')
            ->call('add', 'gallery')
            ->assertSet('showAdd', false);
    }

    public function test_picking_a_header_style_adds_or_switches_the_banner(): void
    {
        $builder = Volt::test('dashboard.website')->set('showAdd', true)
            ->assertSee('Full-width photo, centred')->assertSee('Text beside photo')->assertSee('Your current header');
        $hero = fn () => collect($builder->get('site')['sections'])->firstWhere('type', 'hero');

        $builder->call('add', 'hero', 'banner-center');
        $this->assertSame(['banner', 'center'], [$hero()['settings']['layout'], $hero()['settings']['align']]);
        $this->assertSame($hero()['id'], $builder->get('editing'));

        // Without a banner, the style picked is the one added.
        $builder->call('remove', $hero()['id'])->call('add', 'hero', 'split');
        $this->assertSame('split', $hero()['settings']['layout']);
        $this->assertSame(1, collect($builder->get('site')['sections'])->where('type', 'hero')->count());
    }

    public function test_visitors_cannot_see_the_draft(): void
    {
        Volt::test('dashboard.website')->call('add', 'text')
            ->set('site.sections.4.settings.heading', 'Secret offer');   // the new block sits above visit/cta

        auth()->logout();

        $this->get($this->shop->bookingUrl(['preview' => 'draft']))->assertOk()->assertDontSee('Secret offer');
    }

    public function test_the_signed_preview_link_works_without_a_login(): void
    {
        // The preview runs in a frame on the shop's subdomain, where the owner's
        // login cookie may not arrive, so the signed link alone must be enough.
        Volt::test('dashboard.website')->call('useTemplate', 'bold');
        $url = $this->shop->previewUrl();
        auth()->logout();

        $this->get($url)->assertOk()->assertSee('template-bold');
        $this->get($url.'&t=123')->assertSee('template-bold');                            // the builder's cache-buster
        $this->get(str_replace('signature=', 'signature=x', $url))->assertSee('template-modern'); // tampered: live site
        $this->get($this->shop->bookingUrl(['preview' => 'draft']))->assertSee('template-modern'); // unsigned: live site
    }

    public function test_sections_can_be_reordered_hidden_and_removed(): void
    {
        $builder = Volt::test('dashboard.website');
        $site = $builder->get('site');

        $builder->call('reorder', $this->sectionId($site, 'team'), 1);
        $this->assertSame(['hero', 'team', 'about', 'services', 'reviews', 'visit', 'cta'], $this->types($builder->get('site')));

        $builder->call('toggle', $this->sectionId($site, 'about'));
        $builder->call('remove', $this->sectionId($site, 'cta'));
        $builder->call('publish');

        $this->get($this->shop->bookingUrl())
            ->assertDontSee('About us')   // the description itself still feeds the page's meta description
            ->assertDontSee('Ready for your next appointment?')
            ->assertSeeInOrder(['Meet the team', 'Services &amp; prices'], false);
    }

    public function test_the_booking_menu_cannot_be_hidden_or_removed(): void
    {
        $builder = Volt::test('dashboard.website');
        $services = $this->sectionId($builder->get('site'), 'services');

        $builder->call('toggle', $services);
        $this->assertTrue(collect($builder->get('site')['sections'])->firstWhere('type', 'services')['enabled']);

        $builder->call('remove', $services)->assertForbidden();
    }

    public function test_sections_can_be_added(): void
    {
        $builder = Volt::test('dashboard.website')
            ->call('add', 'gallery')
            ->call('add', 'text')
            ->call('add', 'text');

        $types = $this->types($builder->get('site'));
        $this->assertSame(1, count(array_keys($types, 'gallery')));
        $this->assertSame(2, count(array_keys($types, 'text')));
        // Added above the closing sections.
        $this->assertSame(['visit', 'cta'], array_slice($types, -2));

        // A one-off section that already exists is opened instead of duplicated.
        $builder->call('add', 'gallery');
        $this->assertSame(1, count(array_keys($this->types($builder->get('site')), 'gallery')));
    }

    public function test_reviews_can_be_added_and_shown(): void
    {
        $builder = Volt::test('dashboard.website');
        $reviews = $this->sectionId($builder->get('site'), 'reviews');
        $i = collect($builder->get('site')['sections'])->search(fn ($s) => $s['type'] === 'reviews');

        $builder->call('addItem', $reviews, 'items')
            ->set("site.sections.$i.settings.items.0.quote", 'Best fade in Belfast.')
            ->set("site.sections.$i.settings.items.0.name", 'Ciaran')
            ->call('publish');

        $this->get($this->shop->bookingUrl())->assertSeeInOrder(['What our clients say', 'Best fade in Belfast.', 'Ciaran']);
    }

    public function test_empty_sections_are_not_shown(): void
    {
        // The default page has a reviews section with no reviews yet, and no gallery photos.
        Volt::test('dashboard.website')->call('add', 'gallery')->call('publish');

        $this->get($this->shop->bookingUrl())
            ->assertDontSee('What our clients say')
            ->assertDontSee('Our work');
    }

    public function test_switching_template_keeps_the_sections(): void
    {
        $builder = Volt::test('dashboard.website');
        $before = $this->types($builder->get('site'));

        $builder->call('useTemplate', 'bold')->call('publish');

        $this->assertSame($before, $this->types($builder->get('site')));
        $this->get($this->shop->bookingUrl())
            ->assertSee('template-bold')
            ->assertSee('fonts.bunny.net/css?family=oswald', false)
            ->assertSee('--site-bg: #0f0f10', false)
            ->assertSee('class="scroll-smooth dark"', false);   // Flux's fields and buttons switch to dark too

        // Light templates stay light whatever the visitor's own setting.
        $builder->call('useTemplate', 'classic')->call('publish');
        $this->get($this->shop->bookingUrl())->assertSee('class="scroll-smooth"', false);
    }

    public function test_blush_beauty_template(): void
    {
        Volt::test('dashboard.website')->call('useTemplate', 'blush')->call('publish');

        $this->get($this->shop->bookingUrl())
            ->assertSee('template-blush')
            ->assertSee('fonts.bunny.net/css?family=cormorant-garamond', false)
            ->assertSee('--brand: #a21caf; --brand-fg: #ffffff; --site-bg: #fdf6f9;', false)
            ->assertSee('class="scroll-smooth"', false);
    }

    public function test_switching_template_suggests_a_brand_colour_but_keeps_a_chosen_one(): void
    {
        $builder = Volt::test('dashboard.website');

        // Still on the default colour: take each template's suggestion.
        $builder->call('useTemplate', 'blush')->assertSet('site.brand_color', '#a21caf');
        $builder->call('useTemplate', 'classic')->assertSet('site.brand_color', '#7c4a1e');

        // The owner's own colour survives template switches.
        $builder->set('site.brand_color', '#0ea5e9')
            ->call('useTemplate', 'blush')
            ->assertSet('site.brand_color', '#0ea5e9');
    }

    public function test_reset_to_template_uses_its_starting_sections(): void
    {
        Volt::test('dashboard.website')
            ->call('useTemplate', 'minimal')
            ->call('resetToTemplate')
            ->assertSet('site.template', 'minimal');

        $this->assertSame(ShopSite::TEMPLATES['minimal']['sections'], $this->types($this->shop->fresh()->site(draft: true)->toArray()));
    }

    public function test_discard_returns_to_the_published_site(): void
    {
        $builder = Volt::test('dashboard.website')->call('useTemplate', 'classic');
        $this->assertTrue($this->shop->fresh()->hasUnpublishedSiteChanges());

        $builder->call('discard')->assertSet('site.template', 'modern');
        $this->assertFalse($this->shop->fresh()->hasUnpublishedSiteChanges());
    }

    public function test_a_dark_brand_colour_stays_visible_on_the_dark_template(): void
    {
        Volt::test('dashboard.website')
            ->set('site.brand_color', '#111111')
            ->call('useTemplate', 'bold')
            ->call('publish');

        // Falls back to the template's light text colour for buttons.
        $this->get($this->shop->bookingUrl())->assertSee('--brand: #f4f4f5; --brand-fg: #000000;', false);
    }

    public function test_stored_site_data_is_cleaned(): void
    {
        $site = ShopSite::fromArray([
            'template' => 'nope',
            'brand_color' => 'red; background: url(x)',
            'sections' => [
                ['type' => 'evil', 'settings' => []],
                ['id' => 'abc', 'type' => 'about', 'enabled' => true, 'settings' => ['heading' => str_repeat('x', 500), 'extra' => 'dropped']],
                ['id' => 'abc', 'type' => 'about', 'settings' => []],                        // duplicate one-off section
                ['type' => 'gallery', 'settings' => ['images' => ['sites/999/x.jpg', '../../.env', 'sites/'.$this->shop->id.'/ok.jpg']]],
            ],
        ], $this->shop);

        $data = $site->toArray();
        $this->assertSame('modern', $data['template']);
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $data['brand_color']);
        // Unknown and duplicate sections dropped; the booking menu is always added back.
        $this->assertSame(['services', 'about', 'gallery'], $this->types($data));
        $about = collect($data['sections'])->firstWhere('type', 'about');
        $this->assertSame(80, strlen($about['settings']['heading']));
        $this->assertArrayNotHasKey('extra', $about['settings']);
        // Only this shop's own uploads are allowed.
        $this->assertSame([['path' => 'sites/'.$this->shop->id.'/ok.jpg', 'caption' => '']], collect($data['sections'])->firstWhere('type', 'gallery')['settings']['images']);
    }

    public function test_owner_text_is_escaped(): void
    {
        $builder = Volt::test('dashboard.website');
        $i = collect($builder->get('site')['sections'])->search(fn ($s) => $s['type'] === 'about');
        $builder->set("site.sections.$i.settings.heading", '<script>alert(1)</script>')->call('publish');

        $this->get($this->shop->bookingUrl())
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }
}
