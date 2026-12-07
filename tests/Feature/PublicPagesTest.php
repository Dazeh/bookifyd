<?php

namespace Tests\Feature;

use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_and_explore_list_published_shops_only(): void
    {
        Shop::factory()->create(['name' => 'Visible Barbers', 'city' => 'Newry']);
        Shop::factory()->create(['name' => 'Hidden Barbers', 'is_published' => false]);

        $this->get('/')->assertOk()->assertSee('Visible Barbers')->assertDontSee('Hidden Barbers');
        $this->get(route('explore', ['q' => 'newry']))->assertOk()->assertSee('Visible Barbers')->assertDontSee('Hidden Barbers');
    }

    public function test_home_shows_popular_towns_and_the_plan(): void
    {
        Shop::factory()->count(2)->create(['city' => 'Newry']);
        Shop::factory()->create(['city' => 'Hidden Town', 'is_published' => false]);

        // Billing off: the plan is free.
        $this->get('/')->assertOk()
            ->assertSee(route('explore', ['q' => 'Newry']), false)
            ->assertDontSee('Hidden Town')
            ->assertSee('Free while we\'re getting started', false);

        // Billing on: the real prices and trial.
        config(['services.stripe.secret' => 'sk_test_fake', 'billing.base_price' => 'price_base', 'billing.extra_barber_price' => 'price_extra', 'billing.trial_days' => 14]);
        \Tests\Fakes\FakeStripe::install()
            ->on('get', '/v1/prices/price_base', ['id' => 'price_base', 'object' => 'price', 'unit_amount' => 2900, 'currency' => 'gbp'])
            ->on('get', '/v1/prices/price_extra', ['id' => 'price_extra', 'object' => 'price', 'unit_amount' => 1000, 'currency' => 'gbp']);

        $this->get('/')->assertOk()->assertSee('£29')->assertSee('Each extra team member is £10 a month')->assertSee('Start your 14-day free trial');

        \Tests\Fakes\FakeStripe::uninstall();
    }

    public function test_search_filters_by_type_service_and_opening_day(): void
    {
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2027-01-06 10:00', 'Europe/London'));   // a Wednesday
        $nails = Shop::factory()->create(['name' => 'Polished Nails', 'business_type' => 'nail_salon']);
        $barber = Shop::factory()->create(['name' => 'Sharp Fade', 'business_type' => 'barber']);
        \App\Models\Service::factory()->create(['shop_id' => $nails->id, 'name' => 'Gel manicure']);
        \App\Models\WorkingHour::create(['shop_id' => $barber->id, 'day_of_week' => 3, 'starts_at' => '09:00', 'ends_at' => '17:00']);

        $search = fn () => \Livewire\Volt\Volt::test('public.explore');

        $search()->assertSee('Polished Nails')->assertSee('Sharp Fade')->assertSee('2 results');
        $search()->set('type', 'nail_salon')->assertSee('Polished Nails')->assertDontSee('Sharp Fade');
        $search()->set('q', 'gel manicure')->assertSee('Polished Nails')->assertDontSee('Sharp Fade');   // by service
        $search()->set('openToday', true)->assertSee('Sharp Fade')->assertDontSee('Polished Nails');
        $search()->set('q', 'nothing like this')->assertSee('No businesses match')->call('clearFilters')->assertSee('Polished Nails');

        $this->get(route('explore', ['type' => 'nail_salon']))->assertOk()->assertSee('Polished Nails')->assertDontSee('Sharp Fade');
        $this->get('/')->assertSee(route('explore', ['type' => 'nail_salon']), false)->assertSee('Nail salons');
    }

    public function test_the_sitemap_lists_public_pages_and_visible_shops_with_their_services(): void
    {
        $shop = Shop::factory()->create(['slug' => 'sharp-fade']);
        \App\Models\Service::factory()->for($shop)->create(['name' => 'Skin fade']);
        \App\Models\Service::factory()->for($shop)->create(['name' => 'Old cut', 'is_active' => false]);
        Shop::factory()->create(['slug' => 'hidden-cuts', 'is_published' => false]);

        $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(route('explore'), false)
            ->assertSee($shop->bookingUrl(), false)
            ->assertSee($shop->serviceUrl($shop->services()->where('name', 'Skin fade')->first()), false)
            ->assertDontSee('old-cut')
            ->assertDontSee('hidden-cuts');
    }
}
