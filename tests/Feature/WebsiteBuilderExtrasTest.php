<?php

namespace Tests\Feature;

use App\Enums\DepositType;
use App\Models\Service;
use App\Models\Shop;
use App\Models\SiteVersion;
use App\Support\ImageUpload;
use App\Support\ShopSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** The website builder's newer tools: extra sections, section options, undo, history, sharing and the preview link-up. */
class WebsiteBuilderExtrasTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop(['name' => 'Sharp Fade Barbers', 'city' => 'Belfast', 'address_line1' => '1 High St', 'is_published' => true]);
        $this->actingAs($this->owner);

        // OpenStreetMap's address search: finds "1 High St, Belfast".
        Http::preventStrayRequests();
        Http::fake(['nominatim.openstreetmap.org/*' => fn ($request) => Http::response(
            str_contains($request['q'], 'High St') ? [['lat' => '54.5973', 'lon' => '-5.9301']] : []
        )]);
    }

    private function index($builder, string $type): int|false
    {
        return collect($builder->get('site')['sections'])->search(fn ($s) => $s['type'] === $type);
    }

    private function id($builder, string $type): string
    {
        return collect($builder->get('site')['sections'])->firstWhere('type', $type)['id'];
    }

    public function test_an_announcement_goes_at_the_top_and_hides_itself_after_its_end_date(): void
    {
        $builder = Volt::test('dashboard.website')->call('add', 'announcement');
        $this->assertSame(0, $this->index($builder, 'announcement'));

        $builder->set('site.sections.0.settings.text', 'Closed on Boxing Day')
            ->set('site.sections.0.settings.until', '2027-01-06')
            ->call('publish');

        $this->get($this->shop->bookingUrl())->assertSee('Closed on Boxing Day');

        $this->travelTo(now()->addDays(2));   // 7 Jan
        $this->get($this->shop->bookingUrl())->assertDontSee('Closed on Boxing Day');
    }

    public function test_new_sections_go_below_the_one_being_edited_and_repeatable_ones_can_be_duplicated(): void
    {
        $builder = Volt::test('dashboard.website');
        $builder->call('open', $this->id($builder, 'hero'))->call('add', 'text');
        $this->assertSame('text', $builder->get('site')['sections'][1]['type']);

        $builder->set('site.sections.1.settings.heading', 'Opening offer')->call('duplicate', $builder->get('site')['sections'][1]['id']);
        $sections = $builder->get('site')['sections'];
        $this->assertSame(['text', 'text'], [$sections[1]['type'], $sections[2]['type']]);
        $this->assertSame('Opening offer', $sections[2]['settings']['heading']);
        $this->assertNotSame($sections[1]['id'], $sections[2]['id']);

        // One-off sections can't be copied.
        $builder->call('duplicate', $this->id($builder, 'hero'))->assertForbidden();
    }

    public function test_sections_move_with_buttons(): void
    {
        $builder = Volt::test('dashboard.website');
        $about = $this->id($builder, 'about');
        $at = $this->index($builder, 'about');

        $builder->call('move', $about, 1);
        $this->assertSame($at + 1, $this->index($builder, 'about'));
        $builder->call('move', $about, -1)->call('move', $about, -1);
        $this->assertSame($at - 1, $this->index($builder, 'about'));
    }

    public function test_faq_video_policy_and_featured_services_render(): void
    {
        $this->shop->update(['deposit_type' => DepositType::Percent, 'deposit_value' => 20, 'cancellation_notice_hours' => 48]);
        config(['services.stripe.secret' => 'sk_test_x']);
        $this->shop->forceFill(['stripe_account_id' => 'acct_test', 'stripe_charges_enabled' => true])->save();
        $other = Service::factory()->create(['shop_id' => Shop::factory()->create()->id]);

        $builder = Volt::test('dashboard.website');
        foreach (['faq', 'video', 'policy', 'offers'] as $type) {
            $builder->call('add', $type);
        }

        $faq = $this->index($builder, 'faq');
        $builder->call('addItem', $this->id($builder, 'faq'), 'items')
            ->set("site.sections.$faq.settings.items.0.question", 'Do you take walk-ins?')
            ->set("site.sections.$faq.settings.items.0.answer", 'Yes, when a chair is free.');

        $video = $this->index($builder, 'video');
        $builder->set("site.sections.$video.settings.url", 'https://youtu.be/dQw4w9WgXcQ');

        $offers = $this->id($builder, 'offers');
        $builder->call('addOffer', $offers, $this->haircut->id)
            ->call('addOffer', $offers, $other->id);   // another shop's service is ignored
        $o = $this->index($builder, 'offers');
        $builder->set("site.sections.$o.settings.items.0.badge", 'Most popular');
        $this->assertCount(1, $builder->get('site')['sections'][$o]['settings']['items']);

        $builder->call('publish');

        $this->get($this->shop->bookingUrl())
            ->assertSee('Do you take walk-ins?')
            ->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('A 20% deposit is taken when you book online')
            ->assertSee('at least 2 days before')
            ->assertSee('Most popular')
            ->assertSee('£20');
    }

    public function test_the_add_a_service_menu_calls_the_builder_with_the_section(): void
    {
        $builder = Volt::test('dashboard.website')->call('add', 'offers');
        $offers = $this->id($builder, 'offers');

        // Blade directives don't run inside component attributes, so check the real id is there.
        $builder->assertSeeHtml("\$wire.addOffer('$offers', \$event.target.value)")->assertDontSeeHtml('@js(');
    }

    public function test_video_links_are_recognised(): void
    {
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', ShopSite::videoEmbedUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', ShopSite::videoEmbedUrl('youtube.com/shorts/dQw4w9WgXcQ'));
        $this->assertSame('https://player.vimeo.com/video/123456789', ShopSite::videoEmbedUrl('https://vimeo.com/123456789'));
        $this->assertNull(ShopSite::videoEmbedUrl('https://evil.test/watch?v=dQw4w9WgXcQ'));
        $this->assertNull(ShopSite::videoEmbedUrl('javascript:alert(1)'));
    }

    public function test_reel_links_are_recognised(): void
    {
        $this->assertSame('https://www.instagram.com/reel/C9xYz_1-AbC/embed/', ShopSite::reelEmbed('https://www.instagram.com/reel/C9xYz_1-AbC/?igsh=abc')['src']);
        $this->assertSame('https://www.instagram.com/reel/C9xYz_1-AbC/embed/', ShopSite::reelEmbed('instagram.com/reels/C9xYz_1-AbC')['src']);
        $this->assertSame('https://www.instagram.com/p/C9xYz_1-AbC/embed/', ShopSite::reelEmbed('https://www.instagram.com/someshop/p/C9xYz_1-AbC/')['src']);
        $this->assertSame(['platform' => 'tiktok', 'src' => 'https://www.tiktok.com/player/v1/7312345678901234567?rel=0&autoplay=1', 'link' => 'https://www.tiktok.com/@some.shop/video/7312345678901234567'],
            ShopSite::reelEmbed('https://www.tiktok.com/@some.shop/video/7312345678901234567?lang=en'));
        $this->assertNull(ShopSite::reelEmbed('https://vm.tiktok.com/ZMabc123/'));
        $this->assertNull(ShopSite::reelEmbed('https://evil.test/instagram.com/reel/C9xYz_1-AbC'));
        $this->assertNull(ShopSite::reelEmbed('javascript:alert(1)'));
    }

    public function test_reels_section_shows_tap_to_play_cards_without_loading_anything(): void
    {
        $builder = Volt::test('dashboard.website')->call('add', 'reels');
        $reels = $this->index($builder, 'reels');
        $id = $this->id($builder, 'reels');

        // A new section starts with one empty row; the plus button adds more.
        $this->assertSame([['url' => '', 'cover' => null, 'media' => null]], $builder->get('site')['sections'][$reels]['settings']['urls']);
        $builder->set("site.sections.$reels.settings.urls.0.url", 'https://www.instagram.com/reel/C9xYz_1-AbC/')
            ->call('addItem', $id, 'urls')->set("site.sections.$reels.settings.urls.1.url", 'not a link')
            ->assertSee('Not an Instagram or TikTok video link.')
            ->call('addItem', $id, 'urls')->set("site.sections.$reels.settings.urls.2.url", 'https://www.tiktok.com/@shop/video/7312345678901234567')
            ->assertSee('Add a reel');
        $this->assertCount(3, $builder->get('site')['sections'][$reels]['settings']['urls']);

        // Removing a row.
        $builder->call('addItem', $id, 'urls');
        $builder->call('removeItem', $id, 'urls', 3);
        $this->assertCount(3, $builder->get('site')['sections'][$reels]['settings']['urls']);

        $builder->call('publish');
        $this->get($this->shop->bookingUrl())
            ->assertSee('See our work')
            ->assertSee('Instagram reel')->assertSee('TikTok video')
            ->assertSee('https://www.instagram.com/reel/C9xYz_1-AbC/embed/', false)
            // Inside an x-if template, so the browser doesn't load it until play is pressed.
            ->assertSeeInOrder(['<template x-if="on">', 'https://www.instagram.com/reel/C9xYz_1-AbC/embed/'], false)
            ->assertDontSee('not a link');
    }

    public function test_reels_take_a_cover_photo_and_older_bare_links_still_work(): void
    {
        config(['livewire.temporary_file_upload.cleanup' => false]);   // the test clock is in 2027
        Storage::fake('public');

        $builder = Volt::test('dashboard.website')->call('add', 'reels');
        $reels = $this->index($builder, 'reels');
        $id = $this->id($builder, 'reels');
        $builder
            ->set("site.sections.$reels.settings.urls.0.url", 'https://www.instagram.com/reel/C9xYz_1-AbC/')
            ->set('reelUploads.0', UploadedFile::fake()->image('still.png', 400, 700))
            ->assertHasNoErrors();

        $cover = $builder->get('site')['sections'][$reels]['settings']['urls'][0]['cover'];
        $this->assertStringStartsWith(ShopSite::uploadFolder($this->shop).'/', $cover);
        $builder->call('publish');
        $this->get($this->shop->bookingUrl())->assertSee(Storage::disk('public')->url($cover), false);

        $builder->call('removeReelCover', $id, 0);
        $this->assertNull($builder->get('site')['sections'][$reels]['settings']['urls'][0]['cover']);

        // Drafts saved before covers stored bare links.
        $site = ShopSite::fromArray(['sections' => [['id' => 'r1', 'type' => 'reels', 'settings' => ['urls' => ['https://www.tiktok.com/@a/video/7312345678901234567', 'x']]]]], $this->shop);
        $section = collect($site->sections)->firstWhere('type', 'reels');
        $this->assertSame([['url' => 'https://www.tiktok.com/@a/video/7312345678901234567', 'cover' => null, 'media' => null], ['url' => 'x', 'cover' => null, 'media' => null]], $section['settings']['urls']);
        $this->assertCount(1, ShopSite::reels($section));
    }

    public function test_backgrounds_menu_entries_fonts_and_map(): void
    {
        $builder = Volt::test('dashboard.website');
        $about = $this->index($builder, 'about');
        $visit = $this->index($builder, 'visit');
        $team = $this->id($builder, 'team');

        $builder->set("site.sections.$about.options.background", 'brand')
            ->set("site.sections.$about.settings.body", 'Family-run.')
            ->call('setMenu', $this->id($builder, 'about'), true)
            ->set("site.sections.$about.options.menu_label", 'Our story')
            ->call('setMenu', $team, false)
            ->set("site.sections.$visit.settings.map", true)
            ->set('site.fonts.heading', 'bebas-neue')
            ->set('site.fonts.body', 'not-a-font')
            ->call('publish');

        $site = $this->shop->fresh()->site();
        $this->assertSame('', $site->fonts['body']);   // unknown fonts are dropped
        // About added and renamed, Team taken out; Reviews has no reviews yet so isn't linked.
        $this->assertSame(['about' => 'Our story', 'services' => 'Services', 'visit' => 'Visit us'], $site->navLinks());

        $this->get($this->shop->bookingUrl())
            ->assertSee('--section-bg:', false)
            ->assertSee('Our story')
            ->assertSee('fonts.bunny.net/css?family=bebas-neue:400', false)
            ->assertSee('--font-heading: &#039;Bebas Neue&#039;', false)
            ->assertSee('window.siteMap($el, { pin: [54.5973,-5.9301]', false)   // turning the map on dropped the pin on the address
            ->assertSee('destination=54.5973,-5.9301', false)
            ->assertDontSee('maps.google.com/maps?q=', false);

        // The directions buttons (header banner and location) are on unless they're switched off.
        $builder->set("site.sections.$visit.settings.directions", false)
            ->set('site.sections.'.$this->index($builder, 'hero').'.settings.directions', false)
            ->call('publish');
        $this->get($this->shop->bookingUrl())->assertDontSee('Get directions');

        // A background a section doesn't offer is ignored.
        $builder->set("site.sections.$visit.options.background", 'brand');
        $this->assertSame('auto', $builder->get('site')['sections'][$visit]['options']['background']);
    }

    public function test_the_map_pin_can_be_moved_found_and_removed(): void
    {
        $builder = Volt::test('dashboard.website');
        $visit = $this->index($builder, 'visit');
        $id = $this->id($builder, 'visit');
        $pin = fn () => $builder->get('site')['sections'][$visit]['settings']['pin'];

        $builder->call('setPin', $id, '54.60001234,-5.93')->assertDispatched('site-pin', id: $id, pin: [54.600012, -5.93]);
        $this->assertSame('54.600012,-5.93', $pin());

        $builder->call('setPin', $id, '200,10');   // not a real place
        $this->assertSame('', $pin());

        $builder->call('findPin', $id)->assertHasNoErrors();
        $this->assertSame('54.5973,-5.9301', $pin());

        // An address the map can't find: say so, and leave the pin alone.
        $this->shop->update(['address_line1' => 'Nowhere Lane', 'city' => 'Atlantis', 'postcode' => null]);
        $builder->call('setPin', $id, '')->call('findPin', $id)->assertHasErrors("site.sections.$visit.settings.pin");
        $this->assertSame('', $pin());

        // No pin, no map on the site (even with the map switched on), and nothing from Google.
        $builder->set("site.sections.$visit.settings.map", true)->call('publish');
        $this->get($this->shop->bookingUrl())->assertDontSee('window.siteMap', false)->assertDontSee('maps.google.com/maps?q=', false)
            ->assertSee('Get directions');   // still on for sites saved before the option existed
    }

    public function test_clicking_the_preview_of_a_brand_new_site_opens_the_section(): void
    {
        // Nothing saved yet: the builder and the preview each build the template's sections.
        $this->shop->update(['site' => null, 'site_draft' => null]);
        $builder = Volt::test('dashboard.website');

        $previewIds = collect($this->shop->fresh()->site(draft: true)->sections)->pluck('id');
        $this->assertSame($previewIds->all(), collect($builder->get('site')['sections'])->pluck('id')->all());

        $builder->call('open', $previewIds[1])->assertSet('editing', $previewIds[1]);
    }

    public function test_the_preview_pane_script_is_not_cut_short(): void
    {
        // A double quote inside an x-data attribute ends it early and the rest shows up as text on the page.
        $dom = new \DOMDocument;
        @$dom->loadHTML(Volt::test('dashboard.website')->html());
        $scripts = collect(iterator_to_array((new \DOMXPath($dom))->query('//*[@x-data]')))->map->getAttribute('x-data');

        $preview = $scripts->first(fn ($js) => str_contains($js, "device: 'desktop'"));
        $this->assertNotNull($preview);
        $this->assertStringContainsString('observe(this.$refs.stage)', $preview);
        $this->assertStringContainsString('saved(mode)', $preview);
    }

    public function test_the_top_bar_says_when_the_site_is_not_live_yet(): void
    {
        Volt::test('dashboard.website')->assertSee('View live site')->assertDontSee('not live yet');

        $this->shop->update(['is_published' => false]);
        Volt::test('dashboard.website')->assertSee('View site (not live yet)')->assertSee('Not live yet')
            ->assertDontSee('View live site')->assertDontSee('Everything is published');
    }

    public function test_gallery_photos_can_be_dragged_inside_an_open_section(): void
    {
        // An ignore marker round the open section's settings would stop the photo list inside it dragging too.
        $builder = Volt::test('dashboard.website');
        $builder->call('add', 'gallery')
            ->assertSeeHtml("wire:sort:config=\"{ handle: '[data-section-handle]' }\"")
            ->assertDontSeeHtml('wire:sort:ignore');
    }

    public function test_undo_and_redo(): void
    {
        $builder = Volt::test('dashboard.website')->assertSet('canUndo', false);
        $about = $this->index($builder, 'about');

        $builder->call('useTemplate', 'bold')->assertSet('site.template', 'bold')
            ->call('remove', $this->id($builder, 'about'));
        $this->assertFalse($this->index($builder, 'about'));

        $builder->call('undo');
        $this->assertSame($about, $this->index($builder, 'about'));
        $builder->call('undo')->assertSet('site.template', 'modern')
            ->call('redo')->assertSet('site.template', 'bold');
        $this->assertSame('bold', $this->shop->fresh()->site(draft: true)->template);

        // Typing in one field is one step, not one per pause.
        $builder->set("site.sections.$about.settings.heading", 'A')
            ->set("site.sections.$about.settings.heading", 'Ab')
            ->set("site.sections.$about.settings.heading", 'Abc')
            ->call('undo');
        $this->assertSame('', $builder->get('site')['sections'][$about]['settings']['heading']);
    }

    public function test_published_versions_can_be_restored(): void
    {
        $builder = Volt::test('dashboard.website')->call('useTemplate', 'classic')->call('publish');
        $builder->call('useTemplate', 'bold')->call('publish');

        $versions = SiteVersion::where('shop_id', $this->shop->id)->latest('id')->get();
        $this->assertCount(2, $versions);
        $this->assertSame('classic', $versions[1]->site['template']);

        $builder->call('restoreVersion', $versions[1]->id)->assertSet('site.template', 'classic');
        $this->assertSame('bold', $this->shop->fresh()->site()->template);   // not live until published

        // Another shop's version can't be restored.
        $theirs = SiteVersion::record(Shop::factory()->create(), ['template' => 'blush'], null);
        $builder->call('restoreVersion', $theirs->id)->assertNotFound();
    }

    public function test_only_the_latest_versions_are_kept(): void
    {
        foreach (range(1, SiteVersion::KEEP + 3) as $n) {
            SiteVersion::record($this->shop, ['n' => $n], null);
        }

        $this->assertSame(SiteVersion::KEEP, SiteVersion::where('shop_id', $this->shop->id)->count());
        $this->assertSame(SiteVersion::KEEP + 3, SiteVersion::where('shop_id', $this->shop->id)->latest('id')->first()->site['n']);
    }

    public function test_the_full_width_banner_text_can_be_centred(): void
    {
        $builder = Volt::test('dashboard.website');
        $hero = $this->index($builder, 'hero');
        $builder->set("site.sections.$hero.settings.layout", 'split')->call('edit', $this->id($builder, 'hero'))
            ->assertDontSee('Text position')   // only for the full-width photo
            ->set("site.sections.$hero.settings.layout", 'banner')->assertSee('Text position');

        $this->assertSame('left', $builder->get('site')['sections'][$hero]['settings']['align']);
        $builder->set("site.sections.$hero.settings.align", 'center')->call('publish');

        $this->get($this->shop->bookingUrl())
            ->assertSee('mx-auto max-w-6xl px-4 py-24 sm:py-32 text-center', false)
            ->assertSee('mt-8 flex flex-wrap gap-3 justify-center', false);
    }

    public function test_the_header_can_show_a_bigger_logo_without_the_business_name(): void
    {
        // No logo yet: the name always shows, and the builder says to add one.
        Volt::test('dashboard.website')->set('tab', 'style')->assertSee('Add a logo in');
        $this->get($this->shop->bookingUrl())->assertSee('truncate text-base font-semibold sm:text-lg">Sharp Fade Barbers</span>', false);

        $this->shop->forceFill(['logo_path' => 'logos/sharp-fade.png'])->save();
        Volt::test('dashboard.website')->set('tab', 'style')->assertSee('Logo size')
            ->set('site.header.logo_size', 'xl')
            ->set('site.header.show_name', false)
            ->set('site.header.logo_size', 'huge')   // not a size: back to the default
            ->set('site.header.logo_size', 'large')
            ->call('publish');

        $this->assertSame(['logo_size' => 'large', 'show_name' => false, 'book_button' => true], $this->shop->fresh()->site()->header);
        $this->get($this->shop->bookingUrl())
            ->assertSee('--site-logo-h: 64px;', false)
            ->assertSee('--site-header-h: 88px;', false)
            ->assertSee('aria-label="Sharp Fade Barbers"', false)
            ->assertSee('object-contain object-left sm:h-(--site-logo-h)', false)
            ->assertDontSee('truncate text-base font-semibold sm:text-lg">Sharp Fade Barbers</span>', false);

        // Starting a new template keeps the header choices.
        $this->assertSame('large', ShopSite::fromArray($this->shop->fresh()->site()->toArray(), $this->shop)->withTemplate('classic')->header['logo_size']);
    }

    public function test_search_and_sharing_settings(): void
    {
        Volt::test('dashboard.website')
            ->set('site.seo.title', 'Barber in Belfast | Sharp Fade')
            ->set('site.seo.description', 'Skin fades and beard trims on the Lisburn Road.')
            ->call('publish');

        $this->get($this->shop->bookingUrl())
            ->assertSee('<title>Barber in Belfast | Sharp Fade</title>', false)
            ->assertSee('<meta name="description" content="Skin fades and beard trims on the Lisburn Road." />', false)
            ->assertSee('<meta property="og:description" content="Skin fades and beard trims on the Lisburn Road." />', false);
    }

    public function test_the_preview_can_be_edited_by_clicking_and_keeps_its_scroll_position(): void
    {
        $builder = Volt::test('dashboard.website');
        $about = $this->id($builder, 'about');

        // Clicking a section in the preview opens it.
        $builder->call('open', $about)->assertSet('editing', $about)->assertDispatched('site-editing', id: $about);

        // Text changes redraw the sections; layout changes reload the page.
        $i = $this->index($builder, 'about');
        $builder->set("site.sections.$i.settings.heading", 'Hi')->assertDispatched('site-draft-saved', mode: 'soft');
        $builder->call('toggle', $about)->assertDispatched('site-draft-saved', mode: 'full');

        // The preview page marks sections and talks to the builder; the scroll position doesn't break the signature.
        $this->get($this->shop->previewUrl().'&t=1&y=640')
            ->assertOk()
            ->assertSee('data-site-section=', false)
            ->assertSee('bookifyd-preview', false);

        // The public page has none of that.
        $this->get($this->shop->bookingUrl())->assertDontSee('data-site-section=', false)->assertDontSee('bookifyd-preview', false);

        // Only real sections can be opened.
        $builder->call('open', 'nope')->assertNotFound();
    }

    public function test_photos_are_shrunk_and_saved_as_webp(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP is needed.');
        }
        Storage::fake('public');

        $image = imagecreatetruecolor(2400, 800);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 50, 50));
        $path = tempnam(sys_get_temp_dir(), 'img').'.jpg';
        imagejpeg($image, $path, 95);

        $stored = ImageUpload::store(new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true), 'sites/1', 2000);

        $this->assertStringEndsWith('.webp', $stored);
        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get($stored));
        $this->assertSame([2000, 667], [$width, $height]);

        // Anything GD can't read is stored as it came.
        $pdf = UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf');
        $this->assertStringEndsWith('.pdf', ImageUpload::store($pdf, 'sites/1'));
    }

    public function test_the_hero_focus_point_and_photo_description_are_used(): void
    {
        $builder = Volt::test('dashboard.website');
        $hero = $this->index($builder, 'hero');
        $path = 'sites/'.$this->shop->id.'/hero.jpg';

        $builder->set("site.sections.$hero.settings.image", $path)
            ->set("site.sections.$hero.settings.focus", '20,80')
            ->set("site.sections.$hero.settings.image_alt", 'Our shop front')
            ->call('publish');

        $this->get($this->shop->bookingUrl())->assertSee('alt="Our shop front" style="object-position: 20% 80%"', false);

        $builder->set("site.sections.$hero.settings.focus", '500,-1');
        $this->assertSame('50,50', $builder->get('site')['sections'][$hero]['settings']['focus']);
    }

    public function test_the_header_book_now_button_can_be_hidden(): void
    {
        $button = 'sm:px-4">Book now</a>';
        $this->get($this->shop->bookingUrl())->assertSee($button, false);   // on by default

        Volt::test('dashboard.website')->set('tab', 'style')->assertSee('Show the &quot;Book now&quot; button', false)
            ->set('site.header.book_button', false)->call('publish');

        $this->assertFalse($this->shop->fresh()->site()->header['book_button']);
        $this->get($this->shop->bookingUrl())->assertOk()->assertDontSee($button, false);
    }

    public function test_a_pause_while_typing_keeps_the_space_at_the_end(): void
    {
        $builder = Volt::test('dashboard.website')->call('add', 'announcement')
            ->set('site.sections.0.settings.text', 'Closed on ');

        $this->assertSame('Closed on ', $builder->get('site')['sections'][0]['settings']['text']);
        $this->assertSame('Closed on', $this->shop->fresh()->site_draft['sections'][0]['settings']['text']);
    }
}
