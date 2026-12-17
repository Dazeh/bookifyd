<?php

namespace Tests\Feature;

use App\Models\Package;
use App\Models\Post;
use App\Models\Review;
use App\Models\Service;
use App\Services\BookingService;
use App\Support\ShopSite;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** The website's newer pages and sections: packages, each service's own page, and news posts. */
class SitePagesTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->createShop(['name' => 'Sharp Fade', 'city' => 'Cookstown']);
    }

    private function addSection(string $type): void
    {
        $site = $this->shop->site()->toArray();
        $site['sections'][] = ShopSite::newSection($type, $this->shop);
        $this->shop->update(['site' => $site]);
    }

    /* ------------------------------------------------------------ packages */

    public function test_packages_section_shows_bundles_on_sale_with_the_saving(): void
    {
        $this->addSection('packages');
        // Hidden until there's one on sale.
        $this->get($this->shop->bookingUrl())->assertDontSee('Pay up front for a few visits');

        $this->shop->packages()->create(['service_id' => $this->haircut->id, 'name' => 'Five cuts', 'sessions' => 5, 'price' => 8000, 'valid_months' => 6]);
        $this->shop->packages()->create(['service_id' => $this->haircut->id, 'name' => 'Old deal', 'sessions' => 3, 'price' => 5000, 'is_active' => false]);

        $this->get($this->shop->bookingUrl())
            ->assertSee('Pay up front for a few visits')
            ->assertSeeInOrder(['Five cuts', '5 × Haircut', '£80', '£16 a visit', 'Save £20', 'Use within 6 months'])
            ->assertSee('Ask us at your next visit to buy one.')
            ->assertDontSee('Old deal');
    }

    /* ------------------------------------------------------------ products */

    public function test_owners_list_products_and_the_website_shows_them(): void
    {
        $this->addSection('products');
        $this->get($this->shop->bookingUrl())->assertDontSee('The products we use and love');

        $this->actingAs($this->owner);
        Volt::test('dashboard.products')
            ->call('edit')
            ->set('name', 'Matte clay')
            ->set('brand', 'Reuzel')
            ->set('price', '15.50')
            ->call('save')
            ->assertHasNoErrors()
            ->call('edit')
            ->set('name', 'Beard oil')
            ->set('price', '12')
            ->call('save')
            ->call('edit')
            ->set('name', 'Old stock')
            ->set('price', '5')
            ->call('save');

        $old = $this->shop->products()->where('name', 'Old stock')->sole();
        $oil = $this->shop->products()->where('name', 'Beard oil')->sole();
        Volt::test('dashboard.products')
            ->call('toggle', $old->id)
            ->call('move', $oil->id, -1)
            ->call('edit')->set('name', '')->call('save')->assertHasErrors('name');

        auth()->logout();
        $this->get($this->shop->bookingUrl())
            ->assertSee('The products we use and love')
            ->assertSeeInOrder(['Beard oil', '£12', 'Reuzel', 'Matte clay', '£15.50'])
            ->assertSee('Pick them up in the shop')
            ->assertDontSee('Old stock');
    }

    public function test_the_services_page_has_tabs_with_counts(): void
    {
        $this->shop->products()->create(['name' => 'Matte clay', 'price' => 1500]);

        $this->actingAs($this->owner)->get(route('dashboard.services'))
            ->assertOk()
            ->assertSeeInOrder(['Services', '1', 'Packages', 'Products', '1', 'Memberships'])
            ->assertSee('Haircut')
            ->assertSee('Add service')
            ->assertDontSee('Matte clay');

        $this->get(route('dashboard.services', ['tab' => 'products']))
            ->assertOk()
            ->assertSee('Matte clay')
            ->assertDontSee('Add category');

        $this->get(route('dashboard.services', ['tab' => 'packages']))->assertSee('No packages yet.');
    }

    /* ------------------------------------------------------------ service pages */

    private function review(Service $service, string $comment, int $rating = 5): void
    {
        $booking = app(BookingService::class)->book($this->shop, $service, $this->barber,
            CarbonImmutable::parse('2027-01-05 09:00', 'Europe/London')->addHours(Review::count()), ['name' => 'Pat Murphy', 'email' => 'pat'.Review::count().'@example.com']);
        Review::create(['shop_id' => $this->shop->id, 'booking_id' => $booking->id, 'customer_id' => $booking->customer_id,
            'staff_id' => $this->barber->id, 'rating' => $rating, 'comment' => $comment, 'reviewer_name' => 'Pat M.']);
    }

    public function test_each_service_has_its_own_page_with_its_details(): void
    {
        $this->haircut->update([
            'description' => 'A sharp cut.',
            'details' => "Tight on the sides.\n\nFinished with a hot towel.",
            'included' => ['Consultation', 'Hot towel'],
            'faq' => [['question' => 'Can kids get one?', 'answer' => 'Yes, from age 8.'], ['question' => 'Half done', 'answer' => '']],
        ]);
        $beard = Service::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Beard trim', 'price' => 1000]);
        $beard->staff()->attach($this->barber);
        $this->review($this->haircut, 'Best cut in town.');
        $this->review($beard, 'Lovely beard trim.');

        $url = $this->shop->servicePageUrl($this->haircut);
        $this->assertStringEndsWith('/services/haircut', $url);

        $this->get($url)
            ->assertOk()
            ->assertSee('<title>Haircut in Cookstown · £20 · Sharp Fade</title>', false)
            ->assertSee('<link rel="canonical" href="'.$url.'"', false)
            ->assertSee('"@type":"Service"', false)
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSeeInOrder(['Haircut', '£20', '30min', 'Tight on the sides.', 'Finished with a hot towel.'])
            ->assertSeeInOrder(["What's included", 'Consultation', 'Hot towel'], false)
            ->assertSeeInOrder(['Who does it', 'Jo', 'Next free: today, 09:30'])
            // Only this service's reviews.
            ->assertSee('Best cut in town.')
            ->assertDontSee('Lovely beard trim.')
            ->assertSee('Can kids get one?')
            ->assertDontSee('Half done')
            ->assertSee('Beard trim')
            // Time buttons go into the booking steps with the time picked.
            ->assertSee($this->shop->serviceUrl($this->haircut).'?date=2027-01-05&amp;time=09%3A30', false);

        $this->get($this->shop->bookingUrl().'/services/no-such-thing')->assertNotFound();
    }

    public function test_hidden_sites_keep_their_service_pages_private(): void
    {
        $this->shop->update(['is_published' => false]);
        $this->get($this->shop->servicePageUrl($this->haircut))->assertNotFound();
        $this->actingAs($this->owner)->get($this->shop->servicePageUrl($this->haircut))->assertOk();
    }

    public function test_the_home_page_links_to_each_service_page(): void
    {
        $this->get($this->shop->bookingUrl())
            ->assertSee('href="'.$this->shop->servicePageUrl($this->haircut).'"', false);
    }

    public function test_a_booking_link_with_a_time_goes_straight_to_the_details(): void
    {
        $this->get($this->shop->serviceUrl($this->haircut).'?date=2027-01-06&time=11:00')
            ->assertOk()
            ->assertSee('Your details');

        // A time that isn't free leaves them choosing a time that day.
        $this->get($this->shop->serviceUrl($this->haircut).'?date=2027-01-06&time=03:00')
            ->assertOk()
            ->assertDontSee('Your details');
    }

    public function test_the_services_editor_saves_the_page_details(): void
    {
        $this->actingAs($this->owner);

        Volt::test('dashboard.services')
            ->call('edit', $this->haircut->id)
            ->set('details', 'All about it.')
            ->set('included', "- Consultation\n\n• Hot towel\n")
            ->call('addQuestion')
            ->set('faq.0.question', 'How long?')
            ->set('faq.0.answer', 'Half an hour.')
            ->call('addQuestion')
            ->call('save')
            ->assertHasNoErrors();

        $this->haircut->refresh();
        $this->assertSame('All about it.', $this->haircut->details);
        $this->assertSame(['Consultation', 'Hot towel'], $this->haircut->included);
        $this->assertSame([['question' => 'How long?', 'answer' => 'Half an hour.']], $this->haircut->faq);
    }

    /* ------------------------------------------------------------ news */

    public function test_news_is_hidden_while_switched_off(): void
    {
        config(['booking.news_enabled' => false]);
        $this->addSection('news');
        $post = $this->shop->posts()->create(['title' => 'We are hiring', 'slug' => 'we-are-hiring', 'body' => 'Come and join us.', 'published_at' => now()->subHour()]);

        // Not on the website, its pages or the sitemap...
        $this->get($this->shop->bookingUrl())->assertOk()->assertDontSee('Latest news')->assertDontSee('We are hiring');
        $this->get($this->shop->newsUrl())->assertNotFound();
        $this->get($post->url())->assertNotFound();
        $this->get(route('sitemap'))->assertDontSee($post->url());

        // ...nor in the dashboard, and the website builder can't add it.
        $this->actingAs($this->owner);
        $this->get(route('dashboard'))->assertDontSee(route('dashboard.posts'));
        $this->get(route('dashboard.posts'))->assertNotFound();
        $this->get(route('dashboard.website'))->assertOk()->assertDontSee('Your newest posts');
        Volt::test('dashboard.website')->call('add', 'news')->assertStatus(404);
    }

    public function test_owners_write_and_publish_posts(): void
    {
        config(['booking.news_enabled' => true]);
        $this->actingAs($this->owner);

        Volt::test('dashboard.posts')
            ->call('create')
            ->set('title', 'Looking after your fade')
            ->set('body', "Wash it **gently**.\n\n- Use a soft brush\n- Come back in 3 weeks\n\n<script>alert(1)</script>")
            ->call('save')
            ->assertHasNoErrors();

        Volt::test('dashboard.posts')
            ->call('create')
            ->set('title', 'Christmas hours')
            ->set('body', 'Secret for now.')
            ->set('status', 'draft')
            ->call('save');

        $post = Post::where('title', 'Looking after your fade')->sole();
        $this->assertSame('looking-after-your-fade', $post->slug);
        $this->assertTrue($post->isPublished());

        auth()->logout();

        $this->get($this->shop->newsUrl())
            ->assertOk()
            ->assertSee('Looking after your fade')
            ->assertDontSee('Christmas hours');

        $this->get($post->url())
            ->assertOk()
            ->assertSee('"@type":"BlogPosting"', false)
            ->assertSee('<strong>gently</strong>', false)
            ->assertSee('<li>Use a soft brush</li>', false)
            ->assertDontSee('<script>alert(1)</script>', false);

        // Drafts are only for the team.
        $draft = Post::where('title', 'Christmas hours')->sole();
        $this->get($draft->url())->assertNotFound();
        $this->actingAs($this->owner)->get($draft->url())->assertOk()->assertSee('Only your team can see this.');
    }

    public function test_scheduled_posts_appear_when_their_time_comes(): void
    {
        config(['booking.news_enabled' => true]);
        $post = $this->shop->posts()->create(['title' => 'New year offer', 'slug' => 'new-year-offer', 'body' => 'Ten percent off.', 'published_at' => now()->addDay()]);

        $this->get($this->shop->newsUrl())->assertDontSee('New year offer');

        $this->travel(2)->days();
        $this->get($post->url())->assertOk();
    }

    public function test_latest_news_section_and_sitemap(): void
    {
        config(['booking.news_enabled' => true]);
        $this->addSection('news');
        $this->get($this->shop->bookingUrl())->assertDontSee('All news');

        $post = $this->shop->posts()->create(['title' => 'We are hiring', 'slug' => 'we-are-hiring', 'body' => 'Come and join us.', 'published_at' => now()->subHour()]);

        $this->get($this->shop->bookingUrl())
            ->assertSee('Latest news')
            ->assertSee('We are hiring')
            ->assertSee('Come and join us.');

        $this->get(route('sitemap'))
            ->assertSee($this->shop->servicePageUrl($this->haircut))
            ->assertSee($post->url());
    }
}
