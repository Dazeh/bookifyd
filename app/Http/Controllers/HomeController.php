<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Services\BillingService;
use Illuminate\Contracts\View\View;

/** The home page, aimed at businesses signing up. (The client-first version with a search box is in backups/.) */
class HomeController extends Controller
{
    public function __invoke(BillingService $billing): View
    {
        return view('welcome', [
            'featured' => Shop::published()->withAvg('reviews', 'rating')->withCount('reviews')->latest()->take(6)->get(),
            'prices' => rescue(fn () => $billing->prices(), report: true),
            'included' => config('billing.included_barbers'),
            'trialDays' => config('billing.trial_days'),
        ]);
    }
}
