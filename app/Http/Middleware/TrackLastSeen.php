<?php

namespace App\Http\Middleware;

use App\Support\Presence;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Notes that the signed-in person is around (App\Support\Presence). */
class TrackLastSeen
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        Presence::touch();

        return $response;
    }
}
