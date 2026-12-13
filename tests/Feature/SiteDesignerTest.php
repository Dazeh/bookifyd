<?php

namespace Tests\Feature;

use App\Support\ShopSite;
use App\Support\SiteDesigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

class SiteDesignerTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    public function test_design_it_for_me_builds_a_whole_draft_for_the_shops_sector(): void
    {
        $this->createShop(['name' => 'Sharp Fade Barbers', 'city' => 'Belfast', 'business_type' => 'barber', 'description' => null]);
        $this->actingAs($this->owner);

        $builder = Volt::test('dashboard.website')->call('designForMe')->assertHasNoErrors();

        $draft = $this->shop->fresh()->site_draft;
        $this->assertContains($draft['template'], SiteDesigner::templatesFor($this->shop));
        $this->assertSame($draft, $builder->get('site'));

        $json = json_encode($draft);
        $this->assertStringNotContainsString('{name}', $json);
        $this->assertStringNotContainsString('{in_town}', $json);
        $this->assertStringNotContainsString('{staff', $json);

        $hero = collect($draft['sections'])->firstWhere('type', 'hero');
        $this->assertNotSame('', $hero['settings']['subheading']);
        $this->assertTrue(collect($draft['sections'])->contains('type', 'services'));

        // Pressing it again always changes the look.
        $builder->call('designForMe');
        $again = $this->shop->fresh()->site_draft;
        $this->assertNotSame([$draft['template'], $draft['brand_color']], [$again['template'], $again['brand_color']]);

        // And it can be undone.
        $builder->call('undo');
        $this->assertSame([$draft['template'], $draft['brand_color']], [$this->shop->fresh()->site_draft['template'], $this->shop->fresh()->site_draft['brand_color']]);
    }

    public function test_the_owners_own_content_comes_along(): void
    {
        $this->createShop(['name' => 'Polished', 'city' => 'Cookstown', 'business_type' => 'nail_salon', 'description' => 'Our own words.']);

        $current = ShopSite::defaultFor($this->shop)->toArray();
        $announcement = ShopSite::newSection('announcement', $this->shop);
        $announcement['settings']['text'] = 'Closed on Boxing Day';
        $text = ShopSite::newSection('text', $this->shop);
        $text['settings'] = ['heading' => 'Parking', 'body' => 'Free parking behind the shop.'];
        $faq = ShopSite::newSection('faq', $this->shop);
        $faq['settings']['items'] = [['question' => 'Do you do walk-ins?', 'answer' => 'Sometimes!']];
        $current['sections'] = [...$current['sections'], $announcement, $text, $faq];

        foreach (range(1, 10) as $ignored) {
            $draft = ShopSite::fromArray(SiteDesigner::design($this->shop, $current), $this->shop)->toArray();
            $types = array_column($draft['sections'], 'type');

            $this->assertContains($draft['template'], SiteDesigner::templatesFor($this->shop));
            $this->assertSame('announcement', $types[0]);
            $this->assertContains('text', $types);
            $this->assertSame([['question' => 'Do you do walk-ins?', 'answer' => 'Sometimes!']], collect($draft['sections'])->firstWhere('type', 'faq')['settings']['items']);

            // Their own description is used rather than ours.
            if ($about = collect($draft['sections'])->firstWhere('type', 'about')) {
                $this->assertSame('', $about['settings']['body']);
            }
        }
    }

    public function test_unknown_business_types_get_general_designs(): void
    {
        $this->createShop(['business_type' => 'dog_groomer']);

        $this->assertSame('other', SiteDesigner::sector($this->shop));
        $this->shop->business_type = 'unisex';
        $this->assertSame('hair_salon', SiteDesigner::sector($this->shop));
    }

    public function test_the_builder_shows_the_button(): void
    {
        $this->createShop();
        $this->actingAs($this->owner);

        $this->get(route('dashboard.website'))->assertOk()->assertSee('Design it for me');
    }

    public function test_every_look_uses_real_templates_fonts_banners_and_sections(): void
    {
        $looks = (new \ReflectionClassConstant(SiteDesigner::class, 'LOOKS'))->getValue();
        $copy = (new \ReflectionClassConstant(SiteDesigner::class, 'COPY'))->getValue();

        foreach ($looks as $sector => $set) {
            $this->assertGreaterThanOrEqual(10, count($set), $sector);
            $this->assertSame(count($set), count(array_unique(array_map(fn ($l) => $l[0].$l[1], $set))), "$sector has a repeated look");
            array_walk_recursive($copy[$sector], fn ($text) => $this->assertStringNotContainsString(chr(92), $text, "$sector: stray backslash in: $text"));
            $this->assertEqualsCanonicalizing(['tagline', 'button', 'about_heading', 'about', 'services', 'team', 'gallery', 'reviews', 'cta', 'faq'], array_keys($copy[$sector]));

            foreach ($set as [$template, $brand, $heading, $body, $hero, $sections]) {
                $this->assertArrayHasKey($template, ShopSite::TEMPLATES);
                $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $brand);
                foreach ([$heading, $body] as $font) {
                    $this->assertTrue($font === '' || isset(ShopSite::FONTS[$font]), "$sector: unknown font $font");
                }
                $this->assertArrayHasKey($hero, ShopSite::HERO_STYLES);
                $this->assertContains('services', $sections);
                foreach ($sections as $type) {
                    $this->assertArrayHasKey($type, ShopSite::SECTIONS);
                }
            }
        }
    }

    public function test_backgrounds_vary_but_stay_allowed(): void
    {
        $this->createShop(['business_type' => 'hair_salon']);
        $current = ShopSite::defaultFor($this->shop)->toArray();

        $seen = [];
        foreach (range(1, 40) as $ignored) {
            $raw = SiteDesigner::design($this->shop, $current);
            $clean = ShopSite::fromArray($raw, $this->shop)->toArray();
            $this->assertSame(array_column(array_column($raw['sections'], 'options'), 'background'), array_column(array_column($clean['sections'], 'options'), 'background'));
            $seen[] = implode(',', array_column(array_column($clean['sections'], 'options'), 'background'));
        }

        $this->assertGreaterThan(1, count(array_unique($seen)));
    }
}
