<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform admin pages. Everyone else gets a 404, so the area isn't advertised.
 * "admin:owner" is for pages support admins can't use (prices, settings, emailing everyone).
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next, ?string $role = null): Response
    {
        abort_unless($request->user()?->is_admin, 404);
        abort_if($role === 'owner' && ! $request->user()->isAdminOwner(), 403, 'Only owner admins can use this page.');

        return $next($request);
    }
}
