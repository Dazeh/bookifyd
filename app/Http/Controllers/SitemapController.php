<?php

namespace App\Http\Controllers;

use App\Models\BusinessType;
use App\Models\Shop;
use App\Support\MainSite;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * sitemap.xml for search engines: the main site's public pages, then every shop
 * visitors can see, with a link to each service they can book on its own.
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

            Shop::listed()
                ->with(['services' => fn ($q) => $q->active()->bookableAlone()])
                ->orderBy('id')
                ->each(function (Shop $shop) use ($urls) {
                    $urls->push(['loc' => $shop->bookingUrl(), 'lastmod' => $shop->updated_at]);

                    foreach ($shop->services as $service) {
                        $urls->push(['loc' => $shop->serviceUrl($service), 'lastmod' => $service->updated_at]);
                    }
                });

            return view('sitemap', ['urls' => $urls])->render();
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
