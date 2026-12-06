<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Things an admin can't do while logged in as someone else: passwords, billing, payouts. */
class BlockWhileImpersonating
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(Impersonation::active(), 403, "This isn't available while you're logged in as someone else.");

        return $next($request);
    }
}
