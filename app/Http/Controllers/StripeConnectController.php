<?php

namespace App\Http\Controllers;

use App\Services\StripeService;
use App\Support\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

class StripeConnectController extends Controller
{
    public function connect(StripeService $stripe): RedirectResponse
    {
        abort_unless($stripe->enabled(), 404);

        try {
            return redirect()->away($stripe->connectOnboardingUrl(CurrentShop::getOrFail()));
        } catch (Throwable $e) {
            Log::error('Stripe Connect onboarding failed', ['error' => $e->getMessage()]);

            return redirect()->route('dashboard.settings')->with('error', 'Stripe error: '.$e->getMessage());
        }
    }

    public function return(StripeService $stripe): RedirectResponse
    {
        $shop = CurrentShop::getOrFail();

        try {
            $stripe->refreshAccountStatus($shop);
        } catch (Throwable $e) {
            Log::warning('Could not refresh Stripe account', ['error' => $e->getMessage()]);
        }

        return redirect()->route('dashboard.settings')->with('status', $shop->stripe_charges_enabled
            ? 'Stripe connected – deposits will be paid into your account.'
            : 'Stripe setup is not finished yet. Continue onboarding to receive payouts.');
    }

    public function dashboard(StripeService $stripe): RedirectResponse
    {
        $url = $stripe->dashboardLoginUrl(CurrentShop::getOrFail());

        return $url ? redirect()->away($url) : redirect()->route('dashboard.settings');
    }
}
