<?php

namespace App\Http\Middleware;

use App\Services\CustomDomains;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shops on their own domain (www.jossbarbers.co.uk). Runs before routing.
 *
 * A request to a verified domain is handled exactly as if it came to the shop's subdomain
 * (jos.bookifyd.com), so the shop's routes, Livewire's checks and everything else work
 * unchanged. Links come out on the shop's domain because CustomDomains::rewriteRoot() turns
 * the subdomain into the domain whenever a URL is made; assets are pointed there below.
 *
 * The shop's subdomain itself forwards visitors to its domain, so Google sees one address.
 */
class ServeCustomDomains
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! CustomDomains::enabled()) {
            return $next($request);
        }

        $host = strtolower($request->getHost());

        if ($domain = CustomDomains::domainForHost($host)) {
            return $this->forwards($request)
                ? redirect()->away('https://'.$domain.$request->getRequestUri(), 301)
                : $next($request);
        }

        if ($slug = CustomDomains::slugFor($host)) {
            // The login cookie is for our domain; on theirs the browser would refuse it, and every form would fail.
            config(['session.domain' => null]);

            if (! config('app.asset_url')) {
                URL::useAssetOrigin('https://'.$host);
            }

            // Livewire's file uploads are signed for the address the browser uses: leave those as they are.
            if (! $this->isSignedUpload($request)) {
                $request->headers->set('host', $slug.'.'.config('booking.shop_domain'));
                $request->server->set('HTTP_HOST', $slug.'.'.config('booking.shop_domain'));
            }
        }

        return $next($request);
    }

    /**
     * Visitors' page views. Not the site's own requests (Livewire and Flux stay where the page is),
     * nor signed links (the builder's preview), which are only valid on the subdomain they were made for.
     */
    private function forwards(Request $request): bool
    {
        return $request->isMethod('GET')
            && ! $request->query->has('signature')
            && ! $request->is('livewire*', 'flux*', 'up');
    }

    private function isSignedUpload(Request $request): bool
    {
        return str_contains($request->path(), 'upload-file') || str_contains($request->path(), 'preview-file');
    }
}
