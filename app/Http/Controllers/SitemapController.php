<?php

namespace App\Http\Controllers;

use App\Models\BusinessType;
use App\Models\Shop;
use App\Support\MainSite;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * sitemap.xml for search engines: the main site's public pages, then every shop
 * visitors can see, with each service's own page and its news posts.
 * Shop sites live on their own subdomains; Google accepts them here when the
 * whole domain is verified in Search Console (a Domain property).
 */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $xml = Cache::remember('sitemap', now()->addHour(), function () {
            $urls = collect(['home', 'pricing', 'explore', 'contact', 'privacy', 'terms'])
                ->map(fn ($name) => ['loc' => MainSite::route($name), 'lastmod' => null])
                // Each type of business has its own Explore page ("Nail salons – book online").
                ->merge(collect(array_keys(BusinessType::plurals()))
                    ->map(fn ($type) => ['loc' => MainSite::route('explore', ['type' => $type]), 'lastmod' => null]));

            \App\Models\CampaignPage::published()->orderBy('id')
                ->each(fn ($page) => $urls->push(['loc' => $page->url(), 'lastmod' => $page->updated_at]));

            // A shop on its own domain has its own sitemap there: Google only takes a site's pages from its own.
            Shop::listed()->whereNull('custom_domain_verified_at')
                ->with(['services' => fn ($q) => $q->active()->bookableAlone()])
                ->orderBy('id')
                ->each(fn (Shop $shop) => $urls->push(...self::shopUrls($shop)));

            return view('sitemap', ['urls' => $urls])->render();
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** sitemap.xml on a shop's own website (its subdomain or its own domain): just its pages. */
    public function shop(Shop $shop): Response
    {
        abort_unless(Shop::listed()->whereKey($shop->id)->exists(), 404);

        $xml = Cache::remember("sitemap:{$shop->id}", now()->addHour(), fn () => view('sitemap', [
            'urls' => collect(self::shopUrls($shop->load(['services' => fn ($q) => $q->active()->bookableAlone()]))),
        ])->render());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** A shop's home page, each service's page and its news posts. */
    private static function shopUrls(Shop $shop): array
    {
        $urls = [['loc' => $shop->bookingUrl(), 'lastmod' => $shop->updated_at]];

        foreach ($shop->services as $service) {
            $urls[] = ['loc' => $shop->servicePageUrl($service), 'lastmod' => $service->updated_at];
        }

        if (config('booking.news_enabled')) {
            foreach ($shop->posts()->published()->latest('published_at')->get() as $post) {
                $urls[] = ['loc' => $post->url(), 'lastmod' => $post->updated_at];
            }
        }

        return $urls;
    }
}
