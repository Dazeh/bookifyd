<?php

namespace Tests\Feature;

use App\Support\ShopSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Owners can pick their website's heading and body text colours. */
class SiteFontColoursTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    public function test_colours_are_saved_and_go_live_when_published(): void
    {
        $this->createShop(['is_published' => true]);
        $this->actingAs($this->owner);

        $builder = Volt::test('dashboard.website')
            ->set('site.colors.heading', '#7C3AED')
            ->set('site.colors.text', '#334155')
            ->assertHasNoErrors()
            ->call('publish');

        $this->get($this->shop->bookingUrl())
            ->assertSee('--site-heading: #7c3aed;', false)
            ->assertSee('--site-text: #334155;', false);

        // Back to the template's.
        $builder->set('site.colors.heading', null)->set('site.colors.text', null)->call('publish');
        $this->get($this->shop->bookingUrl())
            ->assertDontSee('--site-heading: #', false)
            ->assertSee('--site-text: '.ShopSite::TEMPLATES[$this->shop->fresh()->site()->template]['palette']['text'].';', false);
    }

    public function test_bad_values_are_ignored(): void
    {
        $this->createShop();

        $site = ShopSite::fromArray(['colors' => ['heading' => 'red; background: url(x)', 'text' => '#12345']] + ShopSite::defaultFor($this->shop)->toArray(), $this->shop);

        $this->assertSame(['heading' => null, 'text' => null], $site->colors);
        $this->assertStringNotContainsString('--site-heading', $site->cssVariables());
    }
}
