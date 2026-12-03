<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Services\BillingService;
use App\Support\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Hand-offs to Stripe for the shop's subscription. Owner only: it's their card. */
class BillingController extends Controller
{
    public function __construct(private BillingService $billing) {}

    public function checkout(): RedirectResponse
    {
        $shop = $this->ownedShop();

        if ($shop->isSubscribed()) {
            return redirect()->route('dashboard.billing');
        }

        return redirect()->away($this->billing->checkoutUrl($shop));
    }

    public function return(Request $request): RedirectResponse
    {
        $shop = $this->ownedShop();

        if (! $this->billing->completeCheckout($shop, (string) $request->query('session_id'))) {
            return redirect()->route('dashboard.billing')->with('error', "We couldn't confirm your subscription. If you were charged, it will show here within a few minutes.");
        }

        $shop->refresh();
        $message = $shop->billingState() === 'trialing'
            ? 'Your free trial has started. You won\'t be charged until '.$shop->trial_ends_at->format('j F').'.'
            : 'Thanks, your subscription is active.';

        return redirect()->route('dashboard')->with('status', $message);
    }

    public function portal(): RedirectResponse
    {
        return redirect()->away($this->billing->portalUrl($this->ownedShop()));
    }

    private function ownedShop(): Shop
    {
        abort_unless($this->billing->enabled(), 404);

        $shop = CurrentShop::getOrFail();
        abort_unless($shop->owner_id === auth()->id(), 403, 'Only the owner can manage billing.');

        return $shop;
    }
}
