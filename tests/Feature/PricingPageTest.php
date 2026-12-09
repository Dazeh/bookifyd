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
}
