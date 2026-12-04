<?php

namespace App\Providers;

use App\Http\Middleware\EnsureShopManager;
use App\Http\Middleware\EnsureShopMember;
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

        // Re-check shop access on every Livewire request, not just the first page load.
        Livewire::addPersistentMiddleware([
            EnsureShopMember::class,
            EnsureShopManager::class,
        ]);
    }
}
