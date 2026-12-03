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
            return redirect()->route('dashboard.billing');
        }

        return $next($request);
    }
}
