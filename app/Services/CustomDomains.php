<?php

namespace App\Services;

use App\Models\Shop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * A shop's website on its own domain, like www.jossbarbers.co.uk.
 *
 * The owner adds a CNAME record pointing their domain at config('booking.custom_domain_target').
 * We check it does, and (with Cloudflare for SaaS set up) add the domain as a custom hostname
 * so Cloudflare issues its certificate. Once both are done the domain is "verified": requests to
 * it are served as the shop's site (App\Http\Middleware\ServeCustomDomains), every link to the
 * shop's site uses it (rewriteRoot) and the old subdomain forwards to it.
 */
class CustomDomains
{
    /** Verified domains by shop slug, for this request. */
    private static ?array $map = null;

    /** While true, links stay on subdomains (see withoutRewriting()). */
    private static bool $paused = false;

    /** Make links that must stay on the shop's subdomain, like the builder's signed preview link. */
    public static function withoutRewriting(callable $callback): mixed
    {
        static::$paused = true;
        try {
            return $callback();
        } finally {
            static::$paused = false;
        }
    }

    public static function enabled(): bool
    {
        return (bool) config('booking.shop_domain') && (bool) config('booking.custom_domain_target');
    }

    /** Whether Cloudflare for SaaS is set up to issue certificates. */
    public static function usesCloudflare(): bool
    {
        return filled(config('services.cloudflare.zone_id')) && filled(config('services.cloudflare.token'));
    }

    /**
     * "https://www.Example.com/about" → "www.example.com". Null for anything that isn't a domain
     * a shop could use (an IP address, a bare word, or one of ours).
     */
    public static function normalise(string $input): ?string
    {
        $host = strtolower(trim($input));
        $host = preg_replace('#^[a-z]+://#', '', $host);
        $host = rtrim(explode('/', explode('?', $host)[0])[0], '.');
        $host = explode(':', $host)[0];

        if (! preg_match('/^(?=.{4,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host)) {
            return null;
        }

        foreach (array_filter([config('booking.shop_domain'), parse_url((string) config('app.url'), PHP_URL_HOST)]) as $ours) {
            if ($host === $ours || str_ends_with($host, '.'.$ours)) {
                return null;
            }
        }

        return $host;
    }

    /** A bare domain (example.com) can't usually have a CNAME: we suggest www. instead. */
    public static function isApex(string $domain): bool
    {
        return substr_count($domain, '.') === 1
            || (bool) preg_match('/^[^.]+\.(co|org|me|ltd|plc|net|ac|gov)\.[a-z]{2}$/', $domain);
    }

    /** @return array<string, string> slug => verified domain */
    public static function map(): array
    {
        if (! static::enabled()) {
            return [];
        }

        return static::$map ??= Cache::rememberForever('custom-domains', fn () => Shop::whereNotNull('custom_domain_verified_at')
            ->whereNotNull('custom_domain')->pluck('custom_domain', 'slug')->all());
    }

    public static function forget(): void
    {
        static::$map = null;
        Cache::forget('custom-domains');
    }

    /** The shop slug a verified domain belongs to. */
    public static function slugFor(string $host): ?string
    {
        $slug = array_search(strtolower($host), static::map(), true);

        return $slug === false ? null : $slug;
    }

    /** The verified domain of a shop's subdomain host ("jos.bookifyd.com" → "www.jossbarbers.co.uk"). */
    public static function domainForHost(string $host): ?string
    {
        $suffix = '.'.config('booking.shop_domain');

        return str_ends_with($host, $suffix) ? (static::map()[substr($host, 0, -strlen($suffix))] ?? null) : null;
    }

    /**
     * For URL::formatHostUsing(): links to a shop's subdomain go to its own domain instead.
     * "https://jos.bookifyd.com" → "https://www.jossbarbers.co.uk".
     */
    public static function rewriteRoot(string $root): string
    {
        if (static::$paused || ! static::enabled() || ! ($host = parse_url($root, PHP_URL_HOST)) || ! ($domain = static::domainForHost($host))) {
            return $root;
        }

        return 'https://'.$domain;
    }

    /* ------------------------------------------------------------------ setting one */

    /** Set (or with null, remove) a shop's domain. It needs checking again before it's used. */
    public function set(Shop $shop, ?string $domain): void
    {
        if ($shop->custom_domain_cf_id && $domain !== $shop->custom_domain) {
            $this->deleteFromCloudflare($shop->custom_domain_cf_id);
        }

        $shop->forceFill([
            'custom_domain' => $domain,
            'custom_domain_verified_at' => null,
            'custom_domain_cf_id' => $domain === $shop->custom_domain ? $shop->custom_domain_cf_id : null,
            'custom_domain_checked_at' => null,
            'custom_domain_error' => null,
        ])->save();

        static::forget();
    }

    /**
     * Check the domain points here and its certificate is ready; verify it if so.
     * Returns true once it's verified. A verified domain that stops pointing here is turned off.
     */
    public function check(Shop $shop): bool
    {
        $domain = $shop->custom_domain;
        if (! $domain) {
            return false;
        }

        $error = $this->dnsProblem($domain);

        if (! $error && static::usesCloudflare()) {
            $error = $this->cloudflareProblem($shop);
        }

        $wasVerified = (bool) $shop->custom_domain_verified_at;
        $shop->forceFill([
            'custom_domain_verified_at' => $error ? null : ($shop->custom_domain_verified_at ?? now()),
            'custom_domain_checked_at' => now(),
            'custom_domain_error' => $error,
        ])->save();

        if ($wasVerified !== ! $error) {
            static::forget();
            if ($wasVerified) {
                Log::warning('Custom domain stopped working', ['shop' => $shop->id, 'domain' => $domain, 'error' => $error]);
            }
        }

        return ! $error;
    }

    /** Null when the domain's DNS points at our target, else what's wrong, for the owner. */
    public function dnsProblem(string $domain): ?string
    {
        $target = strtolower((string) config('booking.custom_domain_target'));
        $cname = collect($this->records($domain, DNS_CNAME))->pluck('target')->map(fn ($t) => rtrim(strtolower($t), '.'));

        if ($cname->contains($target)) {
            return null;
        }

        // Some DNS hosts "flatten" a CNAME into A records (needed on a bare domain): those must match the target's.
        $ours = collect($this->records($target, DNS_A))->pluck('ip');
        $theirs = collect($this->records($domain, DNS_A))->pluck('ip');
        if ($ours->isNotEmpty() && $theirs->isNotEmpty() && $theirs->diff($ours)->isEmpty()) {
            return null;
        }

        return $cname->isNotEmpty()
            ? "{$domain} points at {$cname->first()}, not {$target}."
            : "We can't see a CNAME record for {$domain} pointing at {$target} yet. New records can take a few hours to show.";
    }

    /** DNS lookups, overridable in tests. */
    protected function records(string $host, int $type): array
    {
        return @dns_get_record($host, $type) ?: [];
    }

    /** Add the domain to Cloudflare for SaaS if it isn't yet; null once its certificate is live. */
    private function cloudflareProblem(Shop $shop): ?string
    {
        $api = Http::withToken(config('services.cloudflare.token'))->acceptJson()->timeout(15)
            ->baseUrl('https://api.cloudflare.com/client/v4/zones/'.config('services.cloudflare.zone_id'));

        try {
            if (! $shop->custom_domain_cf_id) {
                $response = $api->post('custom_hostnames', [
                    'hostname' => $shop->custom_domain,
                    'ssl' => ['method' => 'http', 'type' => 'dv', 'settings' => ['min_tls_version' => '1.2']],
                ]);
                // Already there (added before, or by hand): find it.
                $id = $response->json('result.id')
                    ?? $api->get('custom_hostnames', ['hostname' => $shop->custom_domain])->json('result.0.id');
                if (! $id) {
                    Log::error('Cloudflare custom hostname failed', ['shop' => $shop->id, 'errors' => $response->json('errors')]);

                    return 'We couldn\'t set up the certificate for this domain. We\'ve been told and will sort it.';
                }
                $shop->forceFill(['custom_domain_cf_id' => $id])->save();
            }

            $result = $api->get('custom_hostnames/'.$shop->custom_domain_cf_id)->json('result');
        } catch (\Throwable $e) {
            report($e);

            return 'We couldn\'t check the certificate just now. We\'ll try again shortly.';
        }

        if (($result['status'] ?? null) === 'active' && ($result['ssl']['status'] ?? null) === 'active') {
            return null;
        }

        return 'Your domain points here. We\'re getting its security certificate, which usually takes a few minutes.';
    }

    private function deleteFromCloudflare(string $id): void
    {
        if (! static::usesCloudflare()) {
            return;
        }

        try {
            Http::withToken(config('services.cloudflare.token'))->timeout(15)
                ->delete('https://api.cloudflare.com/client/v4/zones/'.config('services.cloudflare.zone_id').'/custom_hostnames/'.$id);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
