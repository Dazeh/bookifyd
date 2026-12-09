<?php

namespace App\Http\Controllers;

use App\Services\BillingService;
use App\Support\TextMessages;
use Illuminate\Contracts\View\View;

/** The pricing page, for businesses weighing it up. Prices come live from Stripe, like the homepage's. */
class PricingController extends Controller
{
    public function __invoke(BillingService $billing): View
    {
        return view('pricing', [
            'prices' => rescue(fn () => $billing->prices(), report: true),
            'included' => max(1, (int) config('billing.included_barbers')),
            'trialDays' => (int) config('billing.trial_days'),
            'platformFee' => (float) config('booking.platform_fee_percent'),
            'textsForAll' => TextMessages::mode() === 'all',
            'textAllowance' => TextMessages::allowance(),
        ]);
    }
}
