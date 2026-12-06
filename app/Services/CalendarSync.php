<?php

namespace App\Services;

use App\Models\CalendarBusyTime;
use App\Models\Staff;
use App\Support\IcsReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\UriInterface;
use App\Exceptions\CalendarFeedException;
use Throwable;

/**
 * Keeps a team member's own calendar (Google, Apple, Outlook) from being double-booked: we read
 * its private address every 15 minutes and block those busy times from online booking.
 *
 * The address is one the person pastes in, so the fetch is fenced in: https only, public
 * internet addresses only (never this server or its network), a size cap and a short timeout.
 */
class CalendarSync
{
    /** Biggest calendar we'll read. A busy personal calendar with years of history is ~2 MB. */
    private const MAX_BYTES = 8 * 1024 * 1024;

    /** How far ahead busy times are kept: as far ahead as clients can book, up to this. */
    private const MAX_DAYS_AHEAD = 180;

    /** Tidy up what people paste: webcal:// links (Apple, Outlook) are https underneath. */
    public static function normaliseUrl(string $url): string
    {
        $url = trim($url);

        return preg_replace('#^webcals?://#i', 'https://', $url);
    }

    /** Why the address can't be used, or null if it looks fine. */
    public static function problemWith(string $url): ?string
    {
        $parts = parse_url($url);
        if (! $parts || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return 'Paste the full address, starting with https:// (or webcal://).';
        }
        if (isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && (int) $parts['port'] !== 443)) {
            return 'That address can\'t be used.';
        }

        return null;
    }

    /** Fetch and store the busy times. Returns how many were found; records the problem on the staff member if it fails. */
    public function sync(Staff $staff): int
    {
        if (blank($staff->calendar_feed_url)) {
            $staff->busyTimes()->delete();

            return 0;
        }

        try {
            $ics = $this->fetch($staff->calendar_feed_url);
            if (! str_contains($ics, 'BEGIN:VCALENDAR')) {
                throw new CalendarFeedException('That address didn\'t return a calendar. Check you copied the secret address in iCal format.');
            }

            $tz = $staff->shop->timezone ?: config('app.timezone');
            $from = CarbonImmutable::now()->subDay();
            $to = CarbonImmutable::now()->addDays(min(self::MAX_DAYS_AHEAD, max(30, (int) $staff->shop->max_advance_days + 1)));
            $busy = IcsReader::busyTimes($ics, $from, $to, $tz);
        } catch (Throwable $e) {
            $staff->forceFill(['calendar_sync_error' => mb_substr($this->explain($e), 0, 250)])->save();

            return 0;
        }

        DB::transaction(function () use ($staff, $busy) {
            $staff->busyTimes()->delete();
            foreach (array_chunk($busy, 500) as $chunk) {
                CalendarBusyTime::insert(array_map(fn ($b) => [
                    'staff_id' => $staff->id,
                    'starts_at' => $b[0]->format('Y-m-d H:i:s'),
                    'ends_at' => $b[1]->format('Y-m-d H:i:s'),
                ], $chunk));
            }
            $staff->forceFill(['calendar_synced_at' => now(), 'calendar_sync_error' => null])->save();
        });

        return count($busy);
    }

    private function fetch(string $url): string
    {
        if ($problem = static::problemWith($url)) {
            throw new CalendarFeedException($problem);
        }
        $this->assertPublicHost(parse_url($url, PHP_URL_HOST));

        $response = Http::timeout(20)
            ->connectTimeout(8)
            ->withUserAgent(config('app.name').' calendar sync')
            ->withOptions([
                'allow_redirects' => [
                    'max' => 3,
                    'protocols' => ['https'],
                    // Each redirect must also stay on the public internet.
                    'on_redirect' => fn (RequestInterface $request, $response, UriInterface $uri) => $this->assertPublicHost($uri->getHost()),
                ],
                'on_headers' => function ($response) {
                    if ((int) $response->getHeaderLine('Content-Length') > self::MAX_BYTES) {
                        throw new CalendarFeedException('That calendar is too big to read.');
                    }
                },
                'progress' => function ($total, $downloaded) {
                    if ($downloaded > self::MAX_BYTES) {
                        throw new CalendarFeedException('That calendar is too big to read.');
                    }
                },
            ])
            ->get($url);

        if ($response->status() === 404 || $response->status() === 401 || $response->status() === 403) {
            throw new CalendarFeedException('The calendar address no longer works (it may have been reset). Paste the new one.');
        }
        if (! $response->successful()) {
            throw new CalendarFeedException('The calendar couldn\'t be reached (error '.$response->status().'). We\'ll keep trying.');
        }

        return $response->body();
    }

    /** Refuse addresses that point inside this server's own network. */
    private function assertPublicHost(?string $host): void
    {
        $host = trim((string) $host, '[]');
        if ($host === '' || strcasecmp($host, 'localhost') === 0) {
            throw new CalendarFeedException('That address can\'t be used.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);

        if ($ips === []) {
            throw new CalendarFeedException('That calendar address couldn\'t be found. Check you copied all of it.');
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new CalendarFeedException('That address can\'t be used.');
            }
        }
    }

    /** @return string[] the host's IPv4 and IPv6 addresses */
    protected function resolve(string $host): array
    {
        return array_merge(
            gethostbynamel($host) ?: [],
            array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'),
        );
    }

    private function explain(Throwable $e): string
    {
        // Our own messages can be thrown from inside the download (size checks, redirects), wrapped by the HTTP client.
        for ($inner = $e; $inner; $inner = $inner->getPrevious()) {
            if ($inner instanceof CalendarFeedException) {
                return $inner->getMessage();
            }
        }
        if ($e instanceof \Illuminate\Http\Client\ConnectionException) {
            return 'The calendar couldn\'t be reached. We\'ll keep trying.';
        }

        report($e);

        return 'The calendar couldn\'t be read. We\'ll keep trying.';
    }
}
