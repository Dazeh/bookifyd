<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="flex min-h-screen flex-col bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <header class="sticky top-0 z-30 border-b border-zinc-200 bg-white/90 backdrop-blur dark:border-zinc-800 dark:bg-zinc-900/90">
            <div class="mx-auto flex h-16 max-w-6xl items-center gap-4 px-4">
                <a href="{{ \App\Support\MainSite::url() }}" class="flex items-center gap-2" wire:navigate>
                    <x-app-logo />
                </a>

                <nav class="ml-6 hidden items-center gap-5 text-sm font-medium text-zinc-600 sm:flex dark:text-zinc-300">
                    <a href="{{ \App\Support\MainSite::route('explore') }}" class="hover:text-zinc-900 dark:hover:text-white" wire:navigate>Find a salon</a>
                    <a href="{{ \App\Support\MainSite::url('/#for-business') }}" class="hover:text-zinc-900 dark:hover:text-white">For business</a>
                    <a href="{{ \App\Support\MainSite::url('/#pricing') }}" class="hover:text-zinc-900 dark:hover:text-white">Pricing</a>
                </nav>

                <div class="ml-auto flex items-center gap-2">
                    @auth
                        <flux:button size="sm" variant="ghost" :href="\App\Support\MainSite::route('my-bookings')" wire:navigate>My bookings</flux:button>
                        @if (auth()->user()->accessibleShops()->exists())
                            <flux:button size="sm" variant="primary" :href="\App\Support\MainSite::route('dashboard')" wire:navigate>Dashboard</flux:button>
                        @endif
                    @else
                        <flux:button size="sm" variant="ghost" :href="\App\Support\MainSite::route('login')" wire:navigate>Log in</flux:button>
                        <flux:button size="sm" variant="primary" :href="\App\Support\MainSite::route('register')" wire:navigate>Sign up</flux:button>
                    @endauth
                </div>
            </div>
        </header>

        <main class="flex-1">
            {{ $slot }}
        </main>

        <footer class="border-t border-zinc-200 bg-white text-sm dark:border-zinc-800 dark:bg-zinc-950">
            <div class="mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:grid-cols-[2fr_1fr_1fr]">
                <div>
                    <x-app-logo />
                    <p class="mt-4 max-w-xs text-zinc-500">Online booking for barbers, hair salons and the people who love a fresh cut.</p>
                </div>
                <div>
                    <div class="font-semibold">Book</div>
                    <ul class="mt-4 space-y-2.5 text-zinc-500">
                        <li><a href="{{ \App\Support\MainSite::route('explore') }}" class="hover:text-zinc-900 dark:hover:text-white" wire:navigate>Find a salon</a></li>
                        <li><a href="{{ \App\Support\MainSite::route('my-bookings') }}" class="hover:text-zinc-900 dark:hover:text-white">My bookings</a></li>
                    </ul>
                </div>
                <div>
                    <div class="font-semibold">For business</div>
                    <ul class="mt-4 space-y-2.5 text-zinc-500">
                        <li><a href="{{ auth()->check() ? \App\Support\MainSite::route('shop.create') : \App\Support\MainSite::route('register', ['type' => 'business']) }}" class="hover:text-zinc-900 dark:hover:text-white">List your business</a></li>
                        <li><a href="{{ \App\Support\MainSite::url('/#pricing') }}" class="hover:text-zinc-900 dark:hover:text-white">Pricing</a></li>
                        <li><a href="{{ \App\Support\MainSite::route('login') }}" class="hover:text-zinc-900 dark:hover:text-white">Business log in</a></li>
                    </ul>
                </div>
            </div>
            <div class="border-t border-zinc-200 dark:border-zinc-800">
                <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-6 text-zinc-500">
                    <span>&copy; {{ date('Y') }} {{ config('app.name') }}</span>
                    <span class="flex gap-5">
                        <a href="{{ \App\Support\MainSite::route('privacy') }}" class="hover:text-zinc-900 dark:hover:text-white">Privacy</a>
                        <a href="{{ \App\Support\MainSite::route('terms') }}" class="hover:text-zinc-900 dark:hover:text-white">Terms</a>
                        @if (config('services.gtm.id'))
                            <button type="button" x-data x-on:click="$dispatch('cookie-settings')" class="hover:text-zinc-900 dark:hover:text-white">Cookie settings</button>
                        @endif
                    </span>
                </div>
            </div>
        </footer>

        @include('partials.cookie-consent')
        @include('partials.impersonation-bar')
        @fluxScripts
    </body>
</html>
