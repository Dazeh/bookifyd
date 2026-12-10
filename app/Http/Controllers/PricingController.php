<?php

namespace App\Http\Controllers;

use App\Services\BillingService;
use App\Support\TextMessages;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

/** The pricing page, for businesses weighing it up. Prices come live from Stripe, like the homepage's. */
class PricingController extends Controller
{
    public function __invoke(BillingService $billing): View
    {
        return view('pricing', $this->plan($billing));
    }

    /**
     * "Bookifyd vs Setmore", for businesses comparing the two. Our side comes from the same live plan.
     * Shared by link only: not in the menus or sitemap, and asks search engines and AI crawlers to leave it out.
     */
    public function setmore(BillingService $billing): Response
    {
        return response()->view('compare.setmore', $this->plan($billing))
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive, noai, noimageai');
    }

    private function plan(BillingService $billing): array
    {
        return [
            'prices' => rescue(fn () => $billing->prices(), report: true),
            'included' => max(1, (int) config('billing.included_barbers')),
            'trialDays' => (int) config('billing.trial_days'),
            'platformFee' => (float) config('booking.platform_fee_percent'),
            'textsForAll' => TextMessages::mode() === 'all',
            'textAllowance' => TextMessages::allowance(),
        ];
    }
}
