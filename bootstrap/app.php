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

        $middleware->web(append: [\App\Http\Middleware\KeepShopSubdomainsOnShopSite::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Keep a record of errors and email the admins (admin → System → Errors). They're still logged as usual.
        $exceptions->report(fn (\Throwable $e) => \App\Support\ErrorMonitor::record($e));
    })->create();
