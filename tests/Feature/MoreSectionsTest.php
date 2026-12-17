<?php

namespace Tests\Feature;

use App\Models\InstagramAccount;
use App\Models\Service;
use App\Models\WaitlistEntry;
use App\Notifications\ShopJobApplication;
use App\Services\BookingService;
use App\Support\ShopSite;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Next free times, Instagram feed, Join the waitlist, Loyalty card, We're hiring, Brands we use and Message us. */
class MoreSectionsTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop(['name' => 'Sharp Fade', 'email' => 'hello@sharp.test', 'phone' => '028 9000 0000', 'is_published' => true]);
        $this->actingAs($this->owner);
    }

    /** Add a section in the builder, change its settings, publish, and return the builder. */
    private function addSection(string $type, array $settings = [])
    {
        $builder = Volt::test('dashboard.website')->call('add', $type);
        $i = collect($builder->get('site')['sections'])->search(fn ($s) => $s['type'] === $type);
        foreach ($settings as $key => $value) {
            $builder->set("site.sections.$i.settings.$key", $value);
        }

        return $builder->call('publish');
    }

    private function home()
    {
        return $this->get($this->shop->bookingUrl())->assertOk();
    }

    public function test_every_new_section_can_be_added_and_has_a_picker_preview(): void
    {
        $builder = Volt::test('dashboard.website');
        foreach (['freetimes', 'instagram', 'waitlist', 'loyalty', 'jobs', 'brands', 'contact'] as $type) {
            $this->assertArrayHasKey($type, ShopSite::SECTIONS);
            $this->assertFileExists(resource_path("views/shop-site/sections/$type.blade.php"));
            $builder->call('add', $type)->assertHasNoErrors();
        }
        $types = collect($builder->get('site')['sections'])->pluck('type');
        $this->assertTrue($types->contains('jobs') && $types->contains('freetimes'));

        // The picker draws a sketch of each.
        $builder->set('showAdd', true)->assertSee('Next free times')->assertSee('Loyalty card')->assertSee('Join the team');
    }

    public function test_next_free_times_link_straight_to_booking_them(): void
    {
        $this->addSection('freetimes', ['count' => '4']);

        $url = $this->shop->serviceUrl($this->haircut).'?'.http_build_query(['date' => '2027-01-05', 'time' => '09:00']);
        $this->home()
            ->assertSee('Next free times')
            ->assertSeeInOrder(['Haircut', 'Today', '09:00', 'Today', '09:15'])
            ->assertSee(e($url), false)
            ->assertDontSee('10:00');   // only four

        // A link like that opens the booking steps on the time.
        $this->get($url)->assertOk()->assertSee('09:00');
    }

    public function test_next_free_times_use_the_most_booked_service_unless_one_is_picked(): void
    {
        $beard = Service::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Beard trim', 'duration_minutes' => 15, 'price' => 1000, 'sort_order' => 5]);
        $beard->staff()->attach($this->barber);
        app(BookingService::class)->book($this->shop, $beard, $this->barber, CarbonImmutable::parse('2027-01-07 12:00', 'Europe/London'), ['name' => 'Pat', 'email' => 'pat@example.com']);

        $site = $this->shop->site();
        $this->assertSame('Beard trim', $site->freeTimesService(['settings' => ['service' => null]])->name);
        $this->assertSame('Haircut', $site->freeTimesService(['settings' => ['service' => $this->haircut->id]])->name);

        // Another shop's service can't be picked.
        $other = Service::factory()->create();
        $builder = $this->addSection('freetimes', ['service' => $other->id]);
        $i = collect($builder->get('site')['sections'])->search(fn ($s) => $s['type'] === 'freetimes');
        $this->assertNull($this->shop->fresh()->site()->sections[$i]['settings']['service']);
    }

    public function test_instagram_feed_shows_the_latest_posts_once_connected(): void
    {
        config(['services.instagram.client_id' => '1', 'services.instagram.client_secret' => 's', 'services.instagram.config_id' => '2']);
        $this->addSection('instagram', ['count' => '4']);

        // Not connected: hidden.
        $this->home()->assertDontSee('Follow us on Instagram');

        Http::fake(['graph.facebook.com/*/1784/media*' => Http::response(['data' => [
            ['id' => '1', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.test/fade.jpg', 'caption' => 'Fresh fade', 'permalink' => 'https://www.instagram.com/p/AAA/'],
            ['id' => '2', 'media_type' => 'VIDEO', 'media_url' => 'https://cdn.test/v.mp4', 'thumbnail_url' => 'https://cdn.test/v.jpg', 'permalink' => 'https://www.instagram.com/reel/BBB/'],
            ['id' => '3', 'media_type' => 'CAROUSEL_ALBUM', 'media_url' => 'https://cdn.test/c.jpg', 'permalink' => 'https://www.instagram.com/p/CCC/'],
        ]])]);
        InstagramAccount::create(['shop_id' => $this->shop->id, 'ig_user_id' => '1784', 'username' => 'sharpfade', 'access_token' => 't']);

        $this->home()
            ->assertSee('Follow us on Instagram')
            ->assertSee('https://cdn.test/fade.jpg')->assertSee('alt="Fresh fade"', false)
            ->assertSee('https://cdn.test/v.jpg')      // a video shows its cover
            ->assertDontSee('https://cdn.test/v.mp4')
            ->assertSee('https://www.instagram.com/sharpfade/');

        // The reels picker still only offers videos.
        $this->assertEquals(['2'], array_keys(\App\Services\Instagram::media($this->shop->fresh())));
    }

    public function test_the_waitlist_takes_a_full_day_and_sends_people_to_book_when_it_is_not(): void
    {
        $this->shop->forceFill(['waitlist_enabled' => true])->save();
        $this->addSection('waitlist');
        $this->home()->assertSee('Fully booked? Join the waitlist');

        // Wednesday has free times: no need to wait.
        Volt::test('public.waitlist-signup', ['shop' => $this->shop])
            ->set('date', '2027-01-06')->set('name', 'Pat')->set('email', 'pat@example.com')
            ->call('join')
            ->assertSet('joined', false)
            ->assertSee('there are free times that day');
        $this->assertSame(0, WaitlistEntry::count());

        // Fill Wednesday up, and it's taken.
        $allDay = Service::factory()->create(['shop_id' => $this->shop->id, 'duration_minutes' => 480]);
        $allDay->staff()->attach($this->barber);
        app(BookingService::class)->book($this->shop, $allDay, $this->barber, CarbonImmutable::parse('2027-01-06 09:00', 'Europe/London'), ['name' => 'Sam', 'email' => 'sam@example.com']);

        Volt::test('public.waitlist-signup', ['shop' => $this->shop])
            ->set('serviceId', $this->haircut->id)->set('date', '2027-01-06')->set('name', 'Pat')->set('email', 'pat@example.com')
            ->call('join')
            ->assertHasNoErrors()
            ->assertSet('joined', true);
        $this->assertDatabaseHas('waitlist_entries', ['shop_id' => $this->shop->id, 'service_id' => $this->haircut->id, 'email' => 'pat@example.com']);

        // A day nobody works isn't a waitlist.
        \App\Models\WorkingHour::where('shop_id', $this->shop->id)->where('day_of_week', 4)->delete();   // Thursdays
        Volt::test('public.waitlist-signup', ['shop' => $this->shop])
            ->set('date', '2027-01-07')->set('name', 'Pat')->set('email', 'pat@example.com')
            ->call('join')->assertHasErrors('date');

        // Waitlists off: the section hides.
        $this->shop->forceFill(['waitlist_enabled' => false])->save();
        $this->home()->assertDontSee('Fully booked? Join the waitlist');
    }

    public function test_loyalty_card_shows_the_stamps_and_reward(): void
    {
        $this->addSection('loyalty', ['visits' => '8', 'reward' => 'Free skin fade']);

        $this->home()->assertSee('Loyalty card')->assertSee('Visit 8: Free skin fade')->assertSee('aria-label="8 visits"', false);
    }

    public function test_job_applications_are_emailed_to_the_shop(): void
    {
        Notification::fake();
        $this->addSection('jobs');
        $this->home()->assertDontSee('Join the team');   // no roles yet

        $builder = Volt::test('dashboard.website')->call('add', 'jobs');
        $i = collect($builder->get('site')['sections'])->search(fn ($s) => $s['type'] === 'jobs');
        $id = $builder->get('site')['sections'][$i]['id'];
        $builder->call('addItem', $id, 'roles')->call('addItem', $id, 'roles')
            ->set("site.sections.$i.settings.roles.0.title", 'Experienced barber')
            ->set("site.sections.$i.settings.roles.0.kind", 'Full-time')
            ->set("site.sections.$i.settings.roles.1.title", 'Chair to rent')
            ->call('publish');

        $this->home()->assertSee('Join the team')->assertSee('Experienced barber')->assertSee('Full-time')->assertSee('Chair to rent');

        $form = Volt::test('public.job-application', ['shop' => $this->shop, 'roles' => ['Experienced barber', 'Chair to rent']])
            ->set('name', 'Alex Smith')->set('email', 'alex@example.com')->set('portfolio', '@alexcuts')
            ->set('message', 'Five years cutting in Belfast, great with fades and beards.')
            ->call('send')->assertHasErrors('role')                       // more than one role: pick one
            ->set('role', 'Made up role')->call('send')->assertHasErrors('role')
            ->set('role', 'Chair to rent')->call('send')->assertHasNoErrors()->assertSet('sent', true);

        Notification::assertSentOnDemand(ShopJobApplication::class, function (ShopJobApplication $n, array $channels, object $notifiable) {
            return $notifiable->routes['mail'] === 'hello@sharp.test'
                && $n->role === 'Chair to rent' && $n->portfolio === 'https://www.instagram.com/alexcuts/'
                && $n->toMail($notifiable)->replyTo[0][0] === 'alex@example.com';
        });

        // The builder's preview sends nothing.
        Volt::test('public.job-application', ['shop' => $this->shop, 'roles' => ['Chair to rent'], 'preview' => true])
            ->set('name', 'Bot')->set('email', 'bot@example.com')->set('message', str_repeat('x', 30))->call('send')->assertSet('sent', false);
        Notification::assertSentOnDemandTimes(ShopJobApplication::class, 1);
    }

    public function test_brands_show_their_logos(): void
    {
        config(['livewire.temporary_file_upload.cleanup' => false]);   // the test clock is in 2027
        Storage::fake('public');
        $builder = Volt::test('dashboard.website')->call('add', 'brands');
        $builder->set('galleryUploads', [\Illuminate\Http\UploadedFile::fake()->image('reuzel.png', 300, 100)]);
        $i = collect($builder->get('site')['sections'])->search(fn ($s) => $s['type'] === 'brands');
        $builder->set("site.sections.$i.settings.images.0.caption", 'Reuzel')->call('publish');

        $this->home()->assertSee('Brands we use')->assertSee('alt="Reuzel"', false)->assertSee('grayscale');
    }

    public function test_message_us_builds_whatsapp_instagram_messenger_and_call_links(): void
    {
        $this->shop->update(['instagram_url' => 'https://www.instagram.com/sharp.fade/', 'facebook_url' => 'https://facebook.com/sharpfadebarbers', 'country' => 'GB']);
        $this->addSection('contact', ['whatsapp' => '07700 900123']);

        $this->home()
            ->assertSee('Message us')
            ->assertSee('https://wa.me/447700900123?text='.rawurlencode('Hi! I have a question about booking.'), false)
            ->assertSee('https://ig.me/m/sharp.fade')
            ->assertSee('https://m.me/sharpfadebarbers')
            ->assertSee('tel:02890000000')
            ->assertDontSee('Email us');   // off unless switched on
    }

    public function test_contact_link_helpers(): void
    {
        $this->assertSame('https://wa.me/353871234567', ShopSite::whatsappLink('087 123 4567', 'IE'));
        $this->assertSame('https://wa.me/447700900123', ShopSite::whatsappLink('+44 (0)7700 900123', 'IE'));
        $this->assertNull(ShopSite::whatsappLink('0612 345 678', 'FR'));   // no code we know: they add it
        $this->assertNull(ShopSite::whatsappLink('', 'GB'));

        $this->assertSame('joe.cuts', ShopSite::instagramUsername('@joe.cuts'));
        $this->assertSame('joe.cuts', ShopSite::instagramUsername('instagram.com/joe.cuts?hl=en'));
        $this->assertNull(ShopSite::instagramUsername('https://www.instagram.com/p/ABC123/'));

        $this->assertSame('100012345', ShopSite::facebookPage('https://www.facebook.com/profile.php?id=100012345'));
        $this->assertNull(ShopSite::facebookPage('https://example.com/joe'));
    }

    public function test_sections_with_nothing_to_show_are_hidden(): void
    {
        $this->shop->update(['phone' => null]);
        $this->addSection('contact', ['call' => true]);   // no number, no links
        $this->addSection('jobs');                         // no roles
        $this->addSection('brands');                       // no logos

        $this->home()->assertDontSee('Message us')->assertDontSee('Join the team')->assertDontSee('Brands we use');
    }
}
