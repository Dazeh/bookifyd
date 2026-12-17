<?php

namespace App\Providers;

use App\Http\Middleware\EnsureShopManager;
use App\Http\Middleware\EnsureShopMember;
use App\Listeners\LogEmails;
use App\Support\Health;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Prices and plan settings changed in the admin area override .env.
        \App\Support\PlatformSettings::applyToConfig();

        // MAIL_MAX_PER_SECOND: queued emails wait their turn (see Notifications\Concerns\SentInBackground).
        \Illuminate\Support\Facades\RateLimiter::for('emails', fn () => \Illuminate\Cache\RateLimiting\Limit::perSecond(max(1, (int) config('mail.max_per_second'))));

        // Links to a shop on its own domain use that domain rather than its subdomain.
        \Illuminate\Support\Facades\URL::formatHostUsing(fn (string $root) => \App\Services\CustomDomains::rewriteRoot($root));

        // Re-check access on every Livewire request, not just the first page load.
        Livewire::addPersistentMiddleware([
            EnsureShopMember::class,
            EnsureShopManager::class,
            \App\Http\Middleware\EnsureAdmin::class,
            \App\Http\Middleware\BlockWhileImpersonating::class,
        ]);

        // The email log (admin → Emails).
        Event::listen(NotificationSent::class, [LogEmails::class, 'sent']);
        Event::listen(JobFailed::class, [LogEmails::class, 'failed']);

        // Demo shops send no emails or texts.
        Event::listen(\Illuminate\Notifications\Events\NotificationSending::class, [\App\Listeners\SkipDemoShopMessages::class, 'sending']);

        // When each scheduled task last ran, for admin → System.
        Event::listen(ScheduledTaskFinished::class, fn ($e) => Health::taskRan($e->task, $e->task->exitCode === null || $e->task->exitCode === 0));
        Event::listen(ScheduledBackgroundTaskFinished::class, fn ($e) => Health::taskRan($e->task, true));
        Event::listen(ScheduledTaskFailed::class, fn ($e) => Health::taskRan($e->task, false, $e->exception->getMessage()));
    }
}
