<?php

namespace App\Http\Middleware;

use App\Support\CurrentShop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The dashboard needs a subscription (trial, paid, or in the grace period after a failed
 * payment). Otherwise send them to Billing to start or restore it.
 */
class EnsureShopSubscribed
{
    public function handle(Request $request, Closure $next): Response
    {
        $shop = CurrentShop::get();

        // Platform admins can look around any shop to help, paid up or not.
        if ($shop && ! $shop->isSubscribed() && ! $request->user()->is_admin) {
            // An owner who hasn't finished setting up goes back to its last step.
            return redirect()->route($shop->needsFirstSubscription() && $shop->owner_id === $request->user()->id ? 'onboarding.trial' : 'dashboard.billing');
        }

        return $next($request);
    }
}
