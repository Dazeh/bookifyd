{{-- title: the page's name, followed by the platform's. fullTitle: the whole title, as is.
     description: the snippet under the title in Google and in link previews.
     canonical: the page's one true address (defaults to this one, without its query).
     schema: structured data for search engines and AI assistants (App\Support\StructuredData).
     noindex: keep the page out of search results (private links, errors). --}}
@props(['title' => null, 'fullTitle' => null, 'description' => null, 'canonical' => null, 'schema' => [], 'noindex' => false])

@php
    $pageTitle = $fullTitle ?? ($title ? $title.' · '.config('app.name') : config('app.name'));
    $description ??= \App\Support\StructuredData::platformDescription();
    $canonical ??= url()->current();
    $shareImage = \App\Support\MainSite::url('images/share.png');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['fullTitle' => $pageTitle])
        <meta name="description" content="{{ $description }}" />
        @if ($noindex)
            <meta name="robots" content="{{ is_string($noindex) ? $noindex : 'noindex' }}" />
        @else
            <link rel="canonical" href="{{ $canonical }}" />
        @endif
        <meta property="og:type" content="website" />
        <meta property="og:site_name" content="{{ config('app.name') }}" />
        <meta property="og:title" content="{{ $pageTitle }}" />
        <meta property="og:description" content="{{ $description }}" />
        <meta property="og:url" content="{{ $canonical }}" />
        <meta property="og:image" content="{{ $shareImage }}" />
        <meta property="og:image:width" content="1200" />
        <meta property="og:image:height" content="630" />
        <meta property="og:image:alt" content="{{ config('app.name') }}: Booked. Done. {{ \App\Support\StructuredData::platformDescription() }}" />
        <meta name="twitter:card" content="summary_large_image" />
        <meta name="twitter:title" content="{{ $pageTitle }}" />
        <meta name="twitter:description" content="{{ $description }}" />
        <meta name="twitter:image" content="{{ $shareImage }}" />
        {!! \App\Support\StructuredData::tags($schema) !!}
    </head>
    <body class="flex min-h-screen flex-col bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <header class="sticky top-0 z-30 border-b border-zinc-200 bg-white/90 backdrop-blur dark:border-zinc-800 dark:bg-zinc-900/90" x-data="{ menu: false }" x-on:keydown.escape.window="menu = false" x-on:livewire:navigating.window="menu = false" x-on:click.outside="menu = false">
            <div class="mx-auto flex h-16 max-w-6xl items-center gap-3 px-4">
                <a href="{{ \App\Support\MainSite::url() }}" class="flex shrink-0 items-center gap-2" wire:navigate>
                    <x-brand-logo class="h-6 text-zinc-900 sm:h-7 dark:text-white" />
                </a>

                <nav class="ml-6 hidden items-center gap-5 text-sm font-medium text-zinc-600 sm:flex dark:text-zinc-300">
                    <a href="{{ \App\Support\MainSite::url('/#for-business') }}" class="hover:text-zinc-900 dark:hover:text-white">For business</a>
                    <a href="{{ \App\Support\MainSite::route('pricing') }}" class="hover:text-zinc-900 dark:hover:text-white">Pricing</a>
                    {{-- From md up: at sm the signed-in buttons need the room. --}}
                    <a href="{{ \App\Support\MainSite::route('contact') }}" class="hidden hover:text-zinc-900 md:inline dark:hover:text-white" wire:navigate>Contact</a>
                </nav>

                {{-- On phones the signed-in buttons are icons, so the bar fits beside the logo. --}}
                <div class="ml-auto flex shrink-0 items-center gap-1 sm:gap-2">
                    {{-- From md up, like Contact: phones need the bar for the account buttons. --}}
                    <div class="mr-2 hidden items-center gap-1 md:flex">
                        @if ($facebook = config('platform.social.facebook'))
                            <a href="{{ $facebook }}" target="_blank" rel="noopener" aria-label="{{ config('app.name') }} on Facebook" class="rounded-md p-1.5 text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white">
                                <svg class="size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.32l-.53 3.5h-2.8V24C19.62 23.1 24 18.1 24 12.07"/></svg>
                            </a>
                        @endif
                        @if ($instagram = config('platform.social.instagram'))
                            <a href="{{ $instagram }}" target="_blank" rel="noopener" aria-label="{{ config('app.name') }} on Instagram" class="rounded-md p-1.5 text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white">
                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4.5"/><circle cx="17.5" cy="6.5" r="0.75" fill="currentColor" stroke="none"/></svg>
                            </a>
                        @endif
                    </div>
                    @auth
                        <flux:button size="sm" variant="ghost" icon="calendar" :href="\App\Support\MainSite::route('my-bookings')" wire:navigate aria-label="My bookings">
                            <span class="max-sm:hidden">My bookings</span>
                        </flux:button>
                        @if (auth()->user()->accessibleShops()->exists())
                            <flux:button size="sm" variant="primary" icon="squares-2x2" :href="\App\Support\MainSite::route('dashboard')" wire:navigate aria-label="Dashboard">
                                <span class="max-sm:hidden">Dashboard</span>
                            </flux:button>
                        @endif
                    @else
                        <flux:button size="sm" variant="ghost" :href="\App\Support\MainSite::route('login')" wire:navigate>Log in</flux:button>
                        <flux:button size="sm" variant="primary" :href="\App\Support\MainSite::route('register')" wire:navigate>Sign up</flux:button>
                    @endauth

                    {{-- Phones: the nav links live behind this menu. --}}
                    <button type="button" class="-mr-1 rounded-md p-2 text-zinc-600 hover:text-zinc-900 sm:hidden dark:text-zinc-300 dark:hover:text-white"
                        x-on:click="menu = !menu" x-bind:aria-expanded="menu" aria-controls="site-menu" aria-label="Menu">
                        <svg x-show="!menu" class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                        <svg x-show="menu" x-cloak class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>
            </div>

            <nav id="site-menu" x-show="menu" x-cloak x-transition.opacity
                class="border-t border-zinc-200 bg-white px-4 pb-4 pt-2 sm:hidden dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex flex-col text-base font-medium text-zinc-700 dark:text-zinc-200">
                    <a href="{{ \App\Support\MainSite::url('/#for-business') }}" class="rounded-lg px-2 py-3 hover:bg-zinc-100 dark:hover:bg-white/5" x-on:click="menu = false">For business</a>
                    <a href="{{ \App\Support\MainSite::route('pricing') }}" class="rounded-lg px-2 py-3 hover:bg-zinc-100 dark:hover:bg-white/5">Pricing</a>
                    <a href="{{ \App\Support\MainSite::route('contact') }}" class="rounded-lg px-2 py-3 hover:bg-zinc-100 dark:hover:bg-white/5" wire:navigate>Contact</a>
                    @auth
                        <a href="{{ \App\Support\MainSite::route('my-bookings') }}" class="rounded-lg px-2 py-3 hover:bg-zinc-100 dark:hover:bg-white/5" wire:navigate>My bookings</a>
                        @if (auth()->user()->accessibleShops()->exists())
                            <a href="{{ \App\Support\MainSite::route('dashboard') }}" class="rounded-lg px-2 py-3 hover:bg-zinc-100 dark:hover:bg-white/5" wire:navigate>Dashboard</a>
                        @endif
                    @else
                        <a href="{{ auth()->check() ? \App\Support\MainSite::route('shop.create') : \App\Support\MainSite::route('register', ['type' => 'business']) }}" class="rounded-lg px-2 py-3 hover:bg-zinc-100 dark:hover:bg-white/5">List your business</a>
                    @endauth
                </div>
                @if (config('platform.social.facebook') || config('platform.social.instagram'))
                    <div class="mt-2 flex gap-2 border-t border-zinc-200 px-1 pt-3 text-sm text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        @if ($facebook = config('platform.social.facebook'))
                            <a href="{{ $facebook }}" target="_blank" rel="noopener" aria-label="{{ config('app.name') }} on Facebook" class="rounded-md p-1.5 hover:text-zinc-900 dark:hover:text-white"><svg class="size-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.32l-.53 3.5h-2.8V24C19.62 23.1 24 18.1 24 12.07"/></svg></a>
                        @endif
                        @if ($instagram = config('platform.social.instagram'))
                            <a href="{{ $instagram }}" target="_blank" rel="noopener" aria-label="{{ config('app.name') }} on Instagram" class="rounded-md p-1.5 hover:text-zinc-900 dark:hover:text-white"><svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4.5"/><circle cx="17.5" cy="6.5" r="0.75" fill="currentColor" stroke="none"/></svg></a>
                        @endif
                    </div>
                @endif
            </nav>
        </header>

        <main class="flex-1">
            {{ $slot }}
        </main>

        <footer class="border-t border-zinc-200 bg-white text-sm dark:border-zinc-800 dark:bg-zinc-950">
            <div class="mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:grid-cols-[2fr_1fr_1fr]">
                <div>
                    <x-app-logo />
                    <p class="mt-3 font-semibold text-brand dark:text-brand-light">Booked. Done.</p>
                    <p class="mt-2 max-w-xs text-zinc-500">Online booking for local businesses, and the people who book them.</p>
                </div>
                <div>
                    <div class="font-semibold">Book</div>
                    <ul class="mt-4 space-y-2.5 text-zinc-500">
                        <li><a href="{{ \App\Support\MainSite::route('explore') }}" class="hover:text-zinc-900 dark:hover:text-white" wire:navigate>Explore</a></li>
                        <li><a href="{{ \App\Support\MainSite::route('my-bookings') }}" class="hover:text-zinc-900 dark:hover:text-white">My bookings</a></li>
                    </ul>
                </div>
                <div>
                    <div class="font-semibold">For business</div>
                    <ul class="mt-4 space-y-2.5 text-zinc-500">
                        <li><a href="{{ auth()->check() ? \App\Support\MainSite::route('shop.create') : \App\Support\MainSite::route('register', ['type' => 'business']) }}" class="hover:text-zinc-900 dark:hover:text-white">List your business</a></li>
                        <li><a href="{{ \App\Support\MainSite::route('pricing') }}" class="hover:text-zinc-900 dark:hover:text-white">Pricing</a></li>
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
                        <a href="{{ \App\Support\MainSite::route('contact') }}" class="hover:text-zinc-900 dark:hover:text-white">Contact</a>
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
