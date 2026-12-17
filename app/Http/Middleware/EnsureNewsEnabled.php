<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** News (shop blog posts) is switched off for now: its pages don't exist until NEWS_ENABLED=true. */
class EnsureNewsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('booking.news_enabled'), 404);

        return $next($request);
    }
}
