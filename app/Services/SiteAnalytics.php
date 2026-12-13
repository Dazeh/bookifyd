<?php

namespace App\Services;

use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Visitor numbers for shop websites, counted on the server: no cookies, nothing stored on the
 * visitor's device, and no IP addresses kept. A visitor is a hash of their IP address and
 * browser with a random salt that's replaced every day and then thrown away, so the same person
 * is one visitor within a day but can't be followed from day to day, or identified.
 *
 * Raw visits are kept for KEEP_DAYS; the nightly analytics:rollup turns them into daily totals.
 */
class SiteAnalytics
{
    /** Days the raw visits are kept for. */
    public const KEEP_DAYS = 90;

    /** The most recent days are counted straight from the raw visits (the nightly rollup may not have run yet). */
    public const LIVE_DAYS = 3;

    /** ?ref= (or utm_source) values, e.g. from the "link for your Instagram bio". */
    public const REF_SOURCES = [
        'instagram' => 'Instagram', 'ig' => 'Instagram', 'facebook' => 'Facebook', 'fb' => 'Facebook',
        'tiktok' => 'TikTok', 'google' => 'Google', 'gbp' => 'Google listing', 'whatsapp' => 'WhatsApp', 'email' => 'Email',
        'qr' => 'QR code', 'x' => 'X', 'twitter' => 'X', 'snapchat' => 'Snapchat', 'youtube' => 'YouTube',
    ];

    /** Where a visitor came from, by the referring site's domain. */
    private const REFERRERS = [
        'instagram.com' => 'Instagram', 'facebook.com' => 'Facebook', 'fb.com' => 'Facebook', 'messenger.com' => 'Facebook',
        'tiktok.com' => 'TikTok', 't.co' => 'X', 'x.com' => 'X', 'twitter.com' => 'X', 'snapchat.com' => 'Snapchat',
        'whatsapp.com' => 'WhatsApp', 'wa.me' => 'WhatsApp', 'youtube.com' => 'YouTube', 'linkedin.com' => 'LinkedIn',
        'pinterest.com' => 'Pinterest', 'bing.com' => 'Other search', 'duckduckgo.com' => 'Other search',
        'yahoo.com' => 'Other search', 'ecosia.org' => 'Other search',
    ];

    private const BOTS = '/bot|crawl|spider|slurp|facebookexternalhit|facebookcatalog|whatsapp\/|telegram|preview|headless|lighthouse|pingdom|uptime|monitor|curl|wget|python|java\/|go-http|okhttp|axios|node-fetch|httpclient|scrapy|feedfetcher/i';

    public function __construct(private InsightsService $insights) {}

    /* ------------------------------------------------------------------ recording */

    /**
     * Count a visit ("view"), a started booking ("start") or a booking made ("book"). Never throws.
     * $source is where a visit came from, when it was worked out on an earlier request (see the shop page).
     */
    public function record(Shop $shop, string $kind, ?Request $request = null, ?string $source = null): void
    {
        $request ??= request();

        try {
            if (! $this->counts($shop, $request)) {
                return;
            }

            $ua = (string) $request->userAgent();

            DB::table('site_visits')->insert([
                'shop_id' => $shop->id,
                'kind' => $kind,
                'visitor' => $this->visitorId($shop, $request),
                'source' => $kind === 'view' ? ($source ?? $this->source($request)) : null,
                'device' => $this->device($ua),
                'country' => $this->country($request),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);   // counting visits must never get in the way of booking
        }
    }

    /** Real visitors only: not the shop's own team, search engines, link previews or prefetches. */
    private function counts(Shop $shop, Request $request): bool
    {
        $ua = (string) $request->userAgent();

        return $ua !== ''
            && ! preg_match(self::BOTS, $ua)
            && ! str_contains(strtolower($request->header('Sec-Purpose', '').$request->header('Purpose', '')), 'prefetch')
            && ! Auth::user()?->canAccessShop($shop);
    }

    /**
     * Whether a page request looks like it came from a real browser. Many scrapers and scanners claim
     * to be Chrome or Safari, but leave out headers every browser sends. (The shop page also only
     * counts a visit once its JavaScript has run, which most bots never do.)
     */
    public function looksLikeBrowser(Request $request): bool
    {
        return filled($request->header('Accept-Language'))
            && str_contains((string) $request->header('Accept'), 'text/html');
    }

    /** The same for one person on one day; impossible to reverse once the day's salt is gone. */
    private function visitorId(Shop $shop, Request $request): string
    {
        $salt = Cache::remember('site-analytics-salt:'.now()->toDateString(), now()->addDays(2), fn () => Str::random(40));
        $ip = $request->header('CF-Connecting-IP') ?: $request->ip();   // the real visitor behind Cloudflare

        return substr(hash_hmac('sha256', $shop->id.'|'.$ip.'|'.$request->userAgent(), $salt), 0, 16);
    }

    public function source(Request $request): string
    {
        $ref = $request->query('ref') ?? $request->query('utm_source');
        if (is_string($ref) && ($key = strtolower(trim($ref))) !== '') {
            $clean = trim(preg_replace('/[^\pL\pN]+/u', ' ', $key));

            return self::REF_SOURCES[$key] ?? ($clean !== '' ? Str::limit(Str::title($clean), 30, '') : 'Direct');
        }

        $host = strtolower((string) parse_url((string) $request->headers->get('referer'), PHP_URL_HOST));
        $host = preg_replace('/^(www|m|l|lm|mobile|web)\./', '', $host);

        if ($host === '' || $host === strtolower($request->getHost())) {
            return 'Direct';
        }
        if (preg_match('/(^|\.)google\.[a-z.]+$/', $host)) {
            return 'Google';
        }
        foreach (self::REFERRERS as $domain => $label) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return $label;
            }
        }
        if ($host === preg_replace('/^www\./', '', strtolower((string) parse_url(config('app.url'), PHP_URL_HOST)))) {
            return config('app.name');   // the marketplace
        }

        return Str::limit($host, 40, '');
    }

    private function device(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $ua) => 'tablet',
            (bool) preg_match('/Mobi|iPhone|iPod|Android/i', $ua) => 'mobile',
            default => 'desktop',
        };
    }

    /** From Cloudflare, which already knows where each visitor is. */
    private function country(Request $request): ?string
    {
        $code = strtoupper((string) $request->header('CF-IPCountry'));

        return preg_match('/^[A-Z]{2}$/', $code) && ! in_array($code, ['XX', 'T1'], true) ? $code : null;
    }

    /* ------------------------------------------------------------------ totals */

    /** Rebuild the daily totals for these days (in the shop's time zone) from the raw visits. */
    public function rollup(Shop $shop, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $from = $from->setTimezone($shop->timezone)->startOfDay();
        $to = $to->setTimezone($shop->timezone)->endOfDay();
        $days = $this->aggregate($shop, $from, $to);

        DB::transaction(function () use ($shop, $from, $to, $days) {
            DB::table('site_stats_daily')->where('shop_id', $shop->id)
                ->whereBetween('date', [$from->toDateString(), $to->toDateString()])->delete();

            $rows = [];
            foreach ($days as $date => $dimensions) {
                foreach ($dimensions as $dimension => $values) {
                    foreach ($values as $value => $counts) {
                        $rows[] = ['shop_id' => $shop->id, 'date' => $date, 'dimension' => $dimension, 'value' => (string) $value] + $counts;
                    }
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('site_stats_daily')->insert($chunk);
            }
        });
    }

    /** Clear out raw visits older than KEEP_DAYS. */
    public function prune(): int
    {
        return DB::table('site_visits')->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }

    /**
     * Counts by day from the raw visits:
     * [date => ['all' => ['' => counts], 'source' => [name => counts], 'device' => ..., 'country' => ...]]
     */
    private function aggregate(Shop $shop, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $sets = [];
        $visits = DB::table('site_visits')->where('shop_id', $shop->id)
            ->whereBetween('created_at', [$start->utc(), $end->utc()])
            ->orderBy('id')->cursor();

        foreach ($visits as $visit) {
            $date = CarbonImmutable::parse($visit->created_at, 'UTC')->setTimezone($shop->timezone)->toDateString();
            $all = &$sets[$date]['all'][''];
            $all ??= ['views' => 0, 'visitors' => [], 'starts' => [], 'books' => 0];

            match ($visit->kind) {
                'start' => $all['starts'][$visit->visitor] = true,
                'book' => $all['books']++,
                default => null,
            };

            if ($visit->kind === 'view') {
                $all['views']++;
                $all['visitors'][$visit->visitor] = true;

                foreach (['source' => $visit->source ?? 'Direct', 'device' => $visit->device, 'country' => $visit->country] as $dimension => $value) {
                    if ($value) {
                        $slot = &$sets[$date][$dimension][$value];
                        $slot ??= ['views' => 0, 'visitors' => [], 'starts' => [], 'books' => 0];
                        $slot['views']++;
                        $slot['visitors'][$visit->visitor] = true;
                        unset($slot);
                    }
                }
            }
            unset($all);
        }

        // Sets of visitors → how many.
        foreach ($sets as $date => $dimensions) {
            foreach ($dimensions as $dimension => $values) {
                foreach ($values as $value => $c) {
                    $sets[$date][$dimension][$value] = ['views' => $c['views'], 'visitors' => count($c['visitors']), 'starts' => count($c['starts']), 'books' => $c['books']];
                }
            }
        }

        return $sets;
    }

    /** Daily totals for a period: stored totals, with the last few days counted live. */
    private function days(Shop $shop, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $tz = $shop->timezone;
        [$start, $end] = [$start->setTimezone($tz), $end->setTimezone($tz)];
        $liveFrom = CarbonImmutable::now($tz)->subDays(self::LIVE_DAYS)->startOfDay();

        $days = [];
        if ($start < $liveFrom) {
            $stored = DB::table('site_stats_daily')->where('shop_id', $shop->id)
                ->whereBetween('date', [$start->toDateString(), $end->min($liveFrom->subDay())->toDateString()])
                ->get();
            foreach ($stored as $row) {
                $days[CarbonImmutable::parse($row->date)->toDateString()][$row->dimension][$row->value] =
                    ['views' => $row->views, 'visitors' => $row->visitors, 'starts' => $row->starts, 'books' => $row->books];
            }
        }

        if ($end >= $liveFrom) {
            $days += $this->aggregate($shop, $start->max($liveFrom), $end);
        }

        return $days;
    }

    /** Everything the "Your website" part of Insights shows, for an InsightsService period. */
    public function report(Shop $shop, array $period): array
    {
        $now = $this->days($shop, $period['start'], $period['end']);
        $before = $this->days($shop, $period['prevStart'], $period['start']->subSecond());

        $total = fn (array $days, string $count) => array_sum(array_map(fn ($d) => $d['all'][''][$count] ?? 0, $days));

        [$visitors, $views, $starts, $books] = [$total($now, 'visitors'), $total($now, 'views'), $total($now, 'starts'), $total($now, 'books')];

        // Visitors over time; each column's tooltip gives its page views.
        $series = $this->insights->emptyBuckets($period['start'], $period['end'], $period['bucket']);
        foreach ($now as $date => $d) {
            $key = $this->insights->bucketKey(CarbonImmutable::parse($date, $shop->timezone), $period['bucket']);
            if (isset($series[$key])) {
                $series[$key]['value'] += $d['all']['']['visitors'] ?? 0;
                $series[$key]['count'] += $d['all']['']['views'] ?? 0;
            }
        }

        $breakdown = function (string $dimension, ?callable $name = null) use ($now) {
            $totals = [];
            foreach ($now as $d) {
                foreach ($d[$dimension] ?? [] as $value => $c) {
                    $label = $name ? $name((string) $value) : (string) $value;
                    $totals[$label] = ($totals[$label] ?? 0) + $c['visitors'];
                }
            }

            return $this->insights->ranked($totals, null);
        };

        return [
            'visitors' => $visitors,
            'views' => $views,
            'starts' => $starts,
            'books' => $books,
            'startRate' => $visitors ? (int) round(min($starts, $visitors) / $visitors * 100) : 0,
            'bookRate' => $visitors ? round(min($books, $visitors) / $visitors * 100, 1) : 0,
            'visitorsChange' => $this->insights->change($visitors, $total($before, 'visitors')),
            'viewsChange' => $this->insights->change($views, $total($before, 'views')),
            'booksChange' => $this->insights->change($books, $total($before, 'books')),
            'series' => $this->insights->points($series, null, 'page view'),
            'sources' => $breakdown('source'),
            'devices' => $breakdown('device', fn ($d) => ucfirst($d)),
            'countries' => $breakdown('country', fn ($code) => class_exists(\Locale::class) ? (\Locale::getDisplayRegion('-'.$code, 'en') ?: $code) : $code),
        ];
    }
}
