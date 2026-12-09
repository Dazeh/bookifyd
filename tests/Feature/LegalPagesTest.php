<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    public function test_the_privacy_policy_and_terms_show_who_runs_the_platform(): void
    {
        config(['legal.name' => 'Pat Owner', 'legal.address' => '1 Main St, Cookstown', 'legal.email' => 'privacy@bookifyd.test']);

        $this->get(route('privacy'))->assertOk()
            ->assertSee('Privacy policy')->assertSee('Pat Owner, 1 Main St, Cookstown')
            ->assertSee('mailto:privacy@bookifyd.test', false)
            ->assertSee('without cookies')->assertSee('ico.org.uk');

        $this->get(route('terms'))->assertOk()
            ->assertSee('Terms and conditions')->assertSee('law of Northern Ireland')
            ->assertSee('free trial of '.config('billing.trial_days').' days');
    }

    public function test_google_analytics_is_only_on_our_own_pages_and_only_with_an_id(): void
    {
        // No ID: no banner, nothing from Google, and the policy says there are no analytics cookies.
        config(['services.gtm.id' => null]);   // whatever .env says
        $this->get('/')->assertDontSee('googletagmanager.com', false)->assertDontSee('Cookie settings');
        $this->get(route('privacy'))->assertSee('We use no analytics, advertising or tracking cookies.')->assertDontSee('Google Analytics');

        config(['services.gtm.id' => 'GTM-ABC1234']);
        $this->get('/')->assertSee('googletagmanager.com/gtm.js', false)->assertSee("encodeURIComponent('GTM-ABC1234')", false)
            ->assertSee('Cookie settings')->assertSee('Reject');
        $this->get(route('login'))->assertSee('GTM-ABC1234', false);
        $this->get(route('privacy'))->assertSee('Google Analytics')->assertSee('_ga')->assertSee('only if you accept')
            ->assertDontSee('We use no analytics');

        // Advertising (the Meta Pixel) off: tags are told advertising cookies are refused, and the policy says so.
        $this->get('/')->assertSee("const ads = false ?", false)->assertDontSee('improve our adverts');
        $this->get(route('privacy'))->assertSee('Advertising features are switched off.')->assertDontSee('Meta Pixel');

        // On: the banner asks about Meta too, accepting allows advertising cookies, and the policy covers it.
        config(['services.gtm.advertising' => true]);
        $this->get('/')->assertSee('improve our adverts')->assertSee("const ads = true ?", false);
        $this->get(route('privacy'))->assertSee('Meta Pixel')->assertSee('_fbp')->assertDontSee('Advertising features are switched off.');
        config(['services.gtm.advertising' => false]);

        // Shop websites ask too, tagging visits with the shop; never the dashboard.
        $this->createShop(['is_published' => true]);
        $this->get($this->shop->bookingUrl())->assertOk()->assertSee('GTM-ABC1234', false)
            ->assertSee("shop_slug: '".$this->shop->slug."'", false)->assertSee('Cookie settings')->assertSee('is run by');
        $this->actingAs($this->owner)->get(route('dashboard'))->assertDontSee('GTM-ABC1234', false);

        // Something that isn't a GTM ID is ignored.
        config(['services.gtm.id' => "GTM-1'); alert(1); ('"]);
        $this->get('/')->assertDontSee('googletagmanager.com', false);
    }

    public function test_they_are_linked_from_the_footers_and_signup(): void
    {
        $this->get('/')->assertSee(route('privacy'), false)->assertSee(route('terms'), false);
        $this->get(route('register', ['type' => 'business']))->assertSee('By continuing you agree to our', false);

        $this->createShop(['is_published' => true]);
        $this->get($this->shop->bookingUrl())->assertSee(route('privacy'), false)->assertSee(route('terms'), false);
    }
}
