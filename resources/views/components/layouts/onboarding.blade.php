{{--
    Setting up a new business: just the logo, the steps and a way out. No sidebar or menus,
    so new owners can get through it without wondering where to click.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-950">
        <header class="border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <div class="mx-auto flex h-16 max-w-3xl items-center justify-between gap-4 px-5">
                <a href="{{ \App\Support\MainSite::route('home') }}" aria-label="{{ config('app.name') }} home">
                    <x-brand-logo class="h-7 text-zinc-900 dark:text-white" />
                </a>
                <div class="flex items-center gap-1">
                    {{-- Only while adding another business: on the trial step the dashboard would just send them back. --}}
                    @if (request()->routeIs('shop.create') && (auth()->user()->is_admin || auth()->user()->accessibleShops()->exists()))
                        <flux:button size="sm" variant="ghost" :href="route('dashboard')">Back to dashboard</flux:button>
                    @endif
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <flux:button size="sm" variant="ghost" type="submit">Log out</flux:button>
                    </form>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-3xl px-5 py-8 sm:py-12">
            {{ $slot }}
        </main>

        <flux:toast />
        @include('partials.impersonation-bar')
        @fluxScripts
    </body>
</html>
