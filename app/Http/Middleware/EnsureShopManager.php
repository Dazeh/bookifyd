<?php

namespace App\Http\Middleware;

use App\Support\CurrentShop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Owners and managers only (settings, services, staff, hours). */
class EnsureShopManager
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(CurrentShop::canManage(), 403, 'Only the shop owner or a manager can do that.');

        return $next($request);
    }
}
