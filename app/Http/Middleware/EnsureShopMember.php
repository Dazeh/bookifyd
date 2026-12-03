<?php

namespace App\Http\Middleware;

use App\Support\CurrentShop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Requires the user to belong to a shop; otherwise sends them to onboarding. */
class EnsureShopMember
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! CurrentShop::get()) {
            return redirect()->route('get-started');
        }

        return $next($request);
    }
}
