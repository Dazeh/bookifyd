<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Main-site routes have no domain, so they also answer on every shop subdomain
 * (sharp-fade.example.com/login, /explore, /dashboard…). Links generated on a shop
 * site point there too. Send those page views to the same path on the main site so
 * the shop subdomain only ever shows the shop itself.
 *
 * Livewire and Flux requests are left alone: they must stay on the page's own origin.
 */
class KeepShopSubdomainsOnShopSite
{
    public function handle(Request $request, Closure $next): Response
    {
        $shopDomain = config('booking.shop_domain');

        if (! $shopDomain
            || ! $request->isMethod('GET')
            || ! str_ends_with($request->getHost(), '.'.$shopDomain)
            || $request->getHost() === parse_url(config('app.url'), PHP_URL_HOST)
            || $request->route()?->getDomain()
            || $this->isFrameworkRoute($request)) {
            return $next($request);
        }

        return redirect()->away(rtrim(config('app.url'), '/').$request->getRequestUri());
    }

    private function isFrameworkRoute(Request $request): bool
    {
        $name = (string) $request->route()?->getName();

        return str_starts_with($name, 'livewire.')
            || str_starts_with($name, 'flux.')
            || $request->is('livewire*', 'flux*', 'up');
    }
}
