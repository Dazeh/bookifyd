<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Services\BillingService;
use Illuminate\Contracts\View\View;

/** The marketplace home page: for clients finding a barber, and for barbers signing up. */
class HomeController extends Controller
{
    public function __invoke(BillingService $billing): View
    {
        return view('welcome', [
            'featured' => Shop::published()->withAvg('reviews', 'rating')->withCount('reviews')->latest()->take(6)->get(),
            // Towns with the most shops, as quick searches.
            'cities' => Shop::published()->whereNotNull('city')->where('city', '!=', '')
                ->selectRaw('city, count(*) as shops')->groupBy('city')->orderByDesc('shops')->limit(5)->pluck('city'),
            'prices' => rescue(fn () => $billing->prices(), report: true),
            'included' => config('billing.included_barbers'),
            'trialDays' => config('billing.trial_days'),
        ]);
    }
}
