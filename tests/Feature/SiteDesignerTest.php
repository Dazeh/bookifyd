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

            $this->assertContains($draft['template'], ['blush', 'modern', 'minimal', 'luxe', 'classic']);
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
}
