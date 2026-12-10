<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The pricing page for businesses. */
class PricingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_pricing_page_shows_the_plan_and_is_linked_from_the_site(): void
    {
        $this->get(route('pricing'))->assertOk()
            ->assertSee('Everything, on every plan')
            ->assertSee('Questions about pricing')
            ->assertSee('<title>Pricing – '.config('app.name').' online booking</title>', false)
            ->assertSee('"@type":"FAQPage"', false);

        $this->get('/')->assertSee('href="'.route('pricing').'"', false);
        $this->get(route('sitemap'))->assertSee(route('pricing'));
    }

    public function test_the_setmore_comparison_page_is_fair_and_hidden_from_menus_and_crawlers(): void
    {
        $this->get(route('compare.setmore'))->assertOk()
            ->assertSee(config('app.name').' vs Setmore')
            ->assertSee('Setmore may suit you better if')
            ->assertSee('href="https://www.setmore.com/pricing"', false)   // where Setmore's side comes from
            ->assertSee("isn't connected to or endorsed by Setmore", false)
            ->assertSee('"@type":"FAQPage"', false);

        // Shared by link only.
        $this->get(route('compare.setmore'))
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, noai, noimageai')
            ->assertSee('<meta name="robots" content="noindex, nofollow, noarchive, noai, noimageai"', false);
        $this->get('/')->assertDontSee('compare/setmore');
        $this->get(route('pricing'))->assertDontSee('compare/setmore');
        $this->get(route('sitemap'))->assertDontSee('compare/setmore');
        $this->assertStringContainsString('Disallow: /compare/', file_get_contents(public_path('robots.txt')));
    }
}
