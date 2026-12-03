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
                    <a href="{{ \App\Support\MainSite::route('explore') }}" class="hover:text-zinc-900 dark:hover:text-white" wire:navigate>Find a barber</a>
                    <a href="{{ \App\Support\MainSite::url('/#for-business') }}" class="hover:text-zinc-900 dark:hover:text-white">For business</a>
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

        <footer class="border-t border-zinc-200 py-8 text-sm text-zinc-500 dark:border-zinc-800">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4">
                <span>&copy; {{ date('Y') }} {{ config('app.name') }}</span>
                <div class="flex gap-4">
                    <a href="{{ \App\Support\MainSite::route('explore') }}" wire:navigate>Find a barber</a>
                    <a href="{{ auth()->check() ? \App\Support\MainSite::route('shop.create') : \App\Support\MainSite::route('register', ['type' => 'business']) }}" wire:navigate>List your business</a>
                </div>
            </div>
        </footer>

        @fluxScripts
    </body>
</html>
