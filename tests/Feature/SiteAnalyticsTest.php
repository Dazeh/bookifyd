<?php

namespace Tests\Feature;

use App\Services\InsightsService;
use App\Services\SiteAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Visitor numbers for shop websites: counted on the server, without cookies. */
class SiteAnalyticsTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1';
    private const LAPTOP = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop(['is_published' => true, 'timezone' => 'Europe/London']);
    }

    private const BROWSER = ['Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8', 'Accept-Language' => 'en-GB,en;q=0.9'];

    /** Open the page as a browser does: load it, then (once the person scrolls, taps or moves the mouse) the follow-up call. */
    private function visit(string $ua = self::PHONE, array $headers = [], array $query = [], bool $runsJavaScript = true): void
    {
        $headers = ['User-Agent' => $ua] + $headers + self::BROWSER;
        $html = $this->withHeaders($headers)->get($this->shop->bookingUrl($query))->assertOk()->getContent();
        $this->flushHeaders();

        if ($runsJavaScript && str_contains($html, '$wire.countVisit()')) {
            preg_match('/wire:snapshot="([^"]+)"/', $html, $m);
            $this->withHeaders(['User-Agent' => $ua, 'X-Livewire' => '1'] + $headers)
                ->postJson(app('livewire')->getUpdateUri(), ['components' => [[
                    'snapshot' => html_entity_decode($m[1]),
                    'updates' => [],
                    'calls' => [['path' => '', 'method' => 'countVisit', 'params' => []]],
                ]]])->assertOk();
            $this->flushHeaders();
        }
    }

    private function report(string $range = '30d'): array
    {
        $period = app(InsightsService::class)->period($range, $this->shop->timezone);

        return app(SiteAnalytics::class)->report($this->shop, $period);
    }

    public function test_visits_are_counted_without_cookies_or_ip_addresses(): void
    {
        $this->visit(self::PHONE, ['CF-IPCountry' => 'IE'], ['ref' => 'instagram']);
        $this->visit(self::PHONE);   // same person again today: one visitor, two page views

        $visit = DB::table('site_visits')->first();
        $this->assertSame(['view', 'Instagram', 'mobile', 'IE'], [$visit->kind, $visit->source, $visit->device, $visit->country]);
        $this->assertSame(16, strlen($visit->visitor));
        $this->assertStringNotContainsString('127.0.0.1', json_encode(DB::table('site_visits')->get()));

        $report = $this->report();
        $this->assertSame([1, 2], [$report['visitors'], $report['views']]);
        $this->assertSame('Instagram', $report['sources'][0]['name']);
        $this->assertSame('Ireland', $report['countries'][0]['name']);
        $this->assertSame('Mobile', $report['devices'][0]['name']);
    }

    public function test_the_same_person_is_a_new_visitor_the_next_day(): void
    {
        $this->visit();
        Carbon::setTestNow(now()->addDay());
        $this->visit();

        $this->assertSame(2, DB::table('site_visits')->distinct()->count('visitor'));
    }

    public function test_bots_link_previews_prefetches_and_the_team_are_not_counted(): void
    {
        $this->visit('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');
        $this->visit('facebookexternalhit/1.1');
        $this->visit(self::LAPTOP, ['Sec-Purpose' => 'prefetch']);
        $this->visit(self::LAPTOP, ['Accept-Language' => '']);   // pretends to be Chrome, but isn't
        $this->visit(self::LAPTOP, runsJavaScript: false);        // never runs the page's JavaScript
        $this->actingAs($this->owner);
        $this->visit(self::LAPTOP);

        $this->assertSame(0, DB::table('site_visits')->count());
    }

    public function test_where_visitors_came_from(): void
    {
        $analytics = app(SiteAnalytics::class);
        $source = fn (array $query = [], ?string $referer = null) => $analytics->source(
            tap(\Illuminate\Http\Request::create('https://sharp-fade.example.test/', 'GET', $query), fn ($r) => $referer && $r->headers->set('referer', $referer))
        );

        $this->assertSame('Direct', $source());
        $this->assertSame('Instagram', $source([], 'https://l.instagram.com/?u=x'));
        $this->assertSame('Google', $source([], 'https://www.google.ie/'));
        $this->assertSame('Facebook', $source([], 'https://m.facebook.com/'));
        $this->assertSame('TikTok', $source(['utm_source' => 'tiktok']));
        $this->assertSame('Spring Flyer', $source(['ref' => 'spring-flyer']));
        $this->assertSame('cookstown-news.co.uk', $source([], 'https://www.cookstown-news.co.uk/best-barbers'));
    }

    public function test_starting_and_making_a_booking_are_counted(): void
    {
        // Opening the page is the visit, counted once it has loaded.
        \Livewire\Livewire::withHeaders(self::BROWSER);
        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('countVisit')->call('countVisit')   // only ever counted once
            ->call('selectService', $this->haircut->id)
            ->call('selectDate', '2027-01-06')->call('selectTime', '11:00')
            ->set('name', 'Pat Client')->set('email', 'pat@example.com')->set('phone', '07700 900000')
            ->call('book')->assertHasNoErrors();

        $this->assertSame(['view', 'start', 'book'], DB::table('site_visits')->orderBy('id')->pluck('kind')->all());
        $report = $this->report();
        $this->assertSame([1, 1, 100, 100.0], [$report['starts'], $report['books'], $report['startRate'], $report['bookRate']]);
    }

    public function test_a_booking_link_for_one_service_counts_the_visit_and_the_start_once_loaded(): void
    {
        $this->visit(runsJavaScript: false);
        $this->get($this->shop->serviceUrl($this->haircut))->assertOk();   // no browser headers
        $this->assertSame(0, DB::table('site_visits')->count());

        $this->withHeaders(['User-Agent' => self::PHONE] + self::BROWSER);
        $html = $this->get($this->shop->serviceUrl($this->haircut))->assertOk()->getContent();
        $this->assertStringContainsString('$wire.countVisit()', $html);
        $this->assertStringContainsString('navigator.webdriver', $html);   // never for a browser a program drives
        $this->assertStringContainsString("'scroll', 'wheel', 'pointerdown', 'pointermove', 'touchstart', 'keydown'", $html);   // only once they do something
    }

    public function test_daily_totals_are_kept_after_old_visits_are_cleared(): void
    {
        // Two visitors ten days ago, then the nightly rollup.
        Carbon::setTestNow(now()->subDays(10));
        $this->visit(self::PHONE);
        $this->visit(self::LAPTOP, query: ['ref' => 'qr']);
        Carbon::setTestNow(now()->addDays(10));

        $this->artisan('analytics:rollup', ['--days' => 12])->assertSuccessful();
        $this->assertSame(2, DB::table('site_stats_daily')->where('dimension', 'all')->value('visitors'));

        // The raw visits go once they're old enough; the totals stay.
        Carbon::setTestNow(now()->addDays(SiteAnalytics::KEEP_DAYS - 5));
        $this->artisan('analytics:rollup')->assertSuccessful();
        $this->assertSame(0, DB::table('site_visits')->count());

        $report = $this->report('12m');
        $this->assertSame(2, $report['visitors']);
        $this->assertEqualsCanonicalizing(['QR code', 'Direct'], array_column($report['sources'], 'name'));
    }

    public function test_insights_shows_the_website_numbers_and_the_builder_gives_tracked_links(): void
    {
        $this->visit(query: ['ref' => 'tiktok']);
        $this->actingAs($this->owner);

        Volt::test('dashboard.insights')->assertSee('Your website')->assertSee('TikTok')->assertSee('Booked online');
        Volt::test('dashboard.website')->set('tab', 'sharing')
            ->assertSee('Tracked links')->assertSee($this->shop->bookingUrl(['ref' => 'instagram']), false);
    }
}
