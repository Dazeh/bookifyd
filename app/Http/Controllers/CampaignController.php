<?php

namespace App\Http\Controllers;

use App\Models\CampaignPage;
use App\Models\Shop;
use App\Services\BillingService;
use App\Services\SiteAnalytics;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** A campaign page (/in/belfast): the pitch to businesses in one place. Admins can preview drafts. */
class CampaignController extends Controller
{
    public function __invoke(Request $request, CampaignPage $campaign, BillingService $billing, SiteAnalytics $analytics): Response
    {
        $admin = (bool) $request->user()?->is_admin;
        abort_unless($campaign->is_published || $admin, 404);

        if ($campaign->is_published && ! $admin && $analytics->looksLikeBrowser($request)) {
            $campaign->increment('views');
        }

        // Businesses already taking bookings there (matched on their town).
        $local = $campaign->slug === 'northern-ireland' ? collect() : Shop::listed()
            ->where('city', 'like', explode('~', $campaign->area)[0].'%')
            ->withAvg('reviews', 'rating')->withCount('reviews')
            ->latest()->take(6)->get();

        $response = response()->view('campaigns.show', [
            'campaign' => $campaign,
            'local' => $local,
            'prices' => rescue(fn () => $billing->prices(), report: true),
            'included' => config('billing.included_barbers'),
            'trialDays' => config('billing.trial_days'),
        ]);

        // Signing up in the next month counts towards this page.
        return $campaign->is_published && ! $admin
            ? $response->withCookie(cookie(CampaignPage::COOKIE, (string) $campaign->id, CampaignPage::COOKIE_DAYS * 24 * 60))
            : $response;
    }
}
