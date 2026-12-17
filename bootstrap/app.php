<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'shop' => \App\Http\Middleware\EnsureShopMember::class,
            'shop.manager' => \App\Http\Middleware\EnsureShopManager::class,
            'subscribed' => \App\Http\Middleware\EnsureShopSubscribed::class,
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
            'not-impersonating' => \App\Http\Middleware\BlockWhileImpersonating::class,
        ]);

        $middleware->validateCsrfTokens(except: ['stripe/webhook', 'twilio/status', 'instagram/deauthorize', 'instagram/deletion']);

        // Shops on their own domains are handled as their subdomain (see the middleware).
        $middleware->prepend(\App\Http\Middleware\ServeCustomDomains::class);

        $middleware->web(append: [\App\Http\Middleware\KeepShopSubdomainsOnShopSite::class, \App\Http\Middleware\TrackLastSeen::class]);
    })
    ->withSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule) {
        // Each runs often but sends once a day per person, at the right local time for each shop.
        $schedule->command('staff:send-daily-schedule')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('clients:send-birthday-messages')->hourly()->withoutOverlapping();
        // Shops' own domains: on once they're ready, off if they stop pointing here.
        $schedule->command('domains:check')->hourly()->withoutOverlapping();
        // Sign-up offers go on just before each trial ends, so the trial doesn't use up their discounted months.
        $schedule->command('billing:apply-signup-offers')->hourly()->withoutOverlapping();
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Keep a record of errors and email the admins (admin → System → Errors). They're still logged as usual.
        $exceptions->report(fn (\Throwable $e) => \App\Support\ErrorMonitor::record($e));
    })->create();
