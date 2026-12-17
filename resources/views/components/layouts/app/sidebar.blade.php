@php
    $currentShop = \App\Support\CurrentShop::get();
    $canManage = \App\Support\CurrentShop::canManage();
    $otherShops = $currentShop ? auth()->user()->accessibleShops()->whereKeyNot($currentShop->id)->get() : collect();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
        {{-- Installable as an app: Add to Home Screen (see public/sw.js). --}}
        <link rel="manifest" href="{{ route('manifest') }}">
        <meta name="theme-color" content="#201521">
        <link rel="apple-touch-icon" href="/icons/icon-180.png">
        {{-- iPhone splash screens (public/splash): one per screen size, or iOS shows white while the app opens. --}}
        @foreach ([[440, 956, 3], [430, 932, 3], [402, 874, 3], [393, 852, 3], [428, 926, 3], [390, 844, 3], [375, 812, 3], [414, 896, 3], [414, 896, 2], [414, 736, 3], [375, 667, 2], [320, 568, 2]] as [$w, $h, $r])
            <link rel="apple-touch-startup-image" href="/splash/iphone-{{ $w * $r }}x{{ $h * $r }}.png"
                media="(device-width: {{ $w }}px) and (device-height: {{ $h }}px) and (-webkit-device-pixel-ratio: {{ $r }}) and (orientation: portrait)">
        @endforeach
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
        <script>
            // The browser offers installing once, early: keep it for our own Install button (partials/install-app).
            window.addEventListener('beforeinstallprompt', (event) => {
                event.preventDefault();
                window.installPrompt = event;
                window.dispatchEvent(new Event('install-available'));
            });
        </script>
    </head>
    <body class="brand-app min-h-screen bg-white dark:bg-zinc-800">
        {{-- Trying out a purple sidebar: "dark brand-sidebar" (see app.css). To revert, put back:
             class="border-r border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900" --}}
        <flux:sidebar sticky stashable class="dark brand-sidebar border-r">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

            <a href="{{ $currentShop ? route('dashboard') : route('home') }}" class="flex justify-center py-1" wire:navigate>
                <x-app-logo />
            </a>

            @if ($currentShop)
                <flux:dropdown position="bottom" align="start">
                    <button type="button" class="brand-sidebar-switcher flex w-full items-center gap-2 rounded-lg border border-zinc-200 bg-white px-2 py-1.5 text-left text-sm dark:border-zinc-700 dark:bg-zinc-800">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-md bg-zinc-800 text-xs font-semibold text-white dark:bg-zinc-200 dark:text-zinc-900">{{ $currentShop->initials() }}</span>
                        <span class="flex-1 truncate font-medium">{{ $currentShop->name }}</span>
                        <flux:icon.chevrons-up-down class="size-4 text-zinc-400" />
                    </button>
                    <flux:menu class="w-[240px]">
                        <flux:menu.item icon="arrow-top-right-on-square" :href="$currentShop->bookingUrl()" target="_blank">View your website</flux:menu.item>
                        @foreach ($otherShops as $shop)
                            <form method="POST" action="{{ route('shop.switch', $shop->id) }}">
                                @csrf
                                <flux:menu.item as="button" type="submit" icon="building-storefront" class="w-full">{{ $shop->name }}</flux:menu.item>
                            </form>
                        @endforeach
                        <flux:menu.separator />
                        <flux:menu.item icon="plus" :href="route('shop.create')" wire:navigate>Add another business</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>

                <flux:navlist variant="outline">
                    <flux:navlist.group heading="Diary" class="grid">
                        <flux:navlist.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>Overview</flux:navlist.item>
                        <flux:navlist.item icon="calendar-days" :href="route('dashboard.calendar')" :current="request()->routeIs('dashboard.calendar')" wire:navigate>Calendar</flux:navlist.item>
                        <flux:navlist.item icon="queue-list" :href="route('dashboard.bookings')" :current="request()->routeIs('dashboard.bookings')" wire:navigate>Bookings</flux:navlist.item>
                        <flux:navlist.item icon="users" :href="route('dashboard.customers')" :current="request()->routeIs('dashboard.customers*')" wire:navigate>Clients</flux:navlist.item>
                    </flux:navlist.group>

                    @if ($canManage)
                        <flux:navlist.group heading="Business" class="grid">
                            <flux:navlist.item icon="chart-bar" :href="route('dashboard.insights')" :current="request()->routeIs('dashboard.insights')" wire:navigate>Insights</flux:navlist.item>
                            <flux:navlist.item icon="star" :href="route('dashboard.reviews')" :current="request()->routeIs('dashboard.reviews')" wire:navigate>Reviews</flux:navlist.item>
                            <flux:navlist.item icon="scissors" :href="route('dashboard.services')" :current="request()->routeIs('dashboard.services')" wire:navigate>Services</flux:navlist.item>
                            <flux:navlist.item icon="user-group" :href="route('dashboard.staff')" :current="request()->routeIs('dashboard.staff*')" wire:navigate>Team</flux:navlist.item>
                            <flux:navlist.item icon="clock" :href="route('dashboard.hours')" :current="request()->routeIs('dashboard.hours')" wire:navigate>Opening hours</flux:navlist.item>
                            @if (\App\Services\GiftVouchers::enabled() || $currentShop->giftVouchers()->exists())
                                <flux:navlist.item icon="gift" :href="route('dashboard.vouchers')" :current="request()->routeIs('dashboard.vouchers')" wire:navigate>Gift vouchers</flux:navlist.item>
                            @endif
                            <flux:navlist.item icon="paint-brush" :href="route('dashboard.website')" :current="request()->routeIs('dashboard.website')" :badge="$currentShop->is_published ? null : 'Hidden'" wire:navigate>Website</flux:navlist.item>
                            @if (config('booking.news_enabled'))
                                <flux:navlist.item icon="newspaper" :href="route('dashboard.posts')" :current="request()->routeIs('dashboard.posts')" wire:navigate>News</flux:navlist.item>
                            @endif
                            <flux:navlist.item icon="cog-6-tooth" :href="route('dashboard.settings')" :current="request()->routeIs('dashboard.settings')" wire:navigate>Settings</flux:navlist.item>
                            @if ($currentShop->owner_id === auth()->id() && $currentShop->billingState() !== 'free')
                                <flux:navlist.item icon="credit-card" :href="route('dashboard.billing')" :current="request()->routeIs('dashboard.billing')" wire:navigate>Billing</flux:navlist.item>
                            @endif
                            @if ($currentShop->owner_id === auth()->id() && app(\App\Services\BillingService::class)->referralsEnabled())
                                <flux:navlist.item icon="gift" :href="route('dashboard.referrals')" :current="request()->routeIs('dashboard.referrals')" wire:navigate>Invite a business</flux:navlist.item>
                            @endif
                        </flux:navlist.group>
                    @endif
                </flux:navlist>
            @else
                <flux:navlist variant="outline">
                    <flux:navlist.group heading="Account" class="grid">
                        <flux:navlist.item icon="calendar" :href="route('my-bookings')" :current="request()->routeIs('my-bookings')" wire:navigate>My bookings</flux:navlist.item>
                        <flux:navlist.item icon="magnifying-glass" :href="route('explore')" wire:navigate>Explore</flux:navlist.item>
                        <flux:navlist.item icon="building-storefront" :href="route('shop.create')" :current="request()->routeIs('shop.create')" wire:navigate>List your business</flux:navlist.item>
                    </flux:navlist.group>
                </flux:navlist>
            @endif

            <flux:spacer />

            @if ($currentShop)
                <flux:navlist variant="outline">
                    <flux:navlist.item icon="lifebuoy" :href="route('dashboard.support')" :current="request()->routeIs('dashboard.support*')" wire:navigate>Help & support</flux:navlist.item>
                    <flux:navlist.item icon="calendar" :href="route('my-bookings')" wire:navigate>My own bookings</flux:navlist.item>
                </flux:navlist>
            @endif

            <!-- Desktop User Menu -->
            <flux:dropdown position="bottom" align="start">
                <flux:profile
                    :name="auth()->user()->name"
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevrons-up-down"
                />

                @include('partials.user-menu')
            </flux:dropdown>
        </flux:sidebar>

        <!-- Mobile User Menu -->
        {{-- Phones: the same Plum Ink as the sidebar, with the logo. --}}
        <flux:header class="dark brand-sidebar border-b lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <a href="{{ $currentShop ? route('dashboard') : route('home') }}" class="ml-2 flex items-center" wire:navigate aria-label="{{ config('app.name') }}">
                <x-app-logo class="!h-6" />
            </a>

            <flux:spacer />

            @if ($currentShop)
                <flux:button variant="ghost" icon="magnifying-glass" x-on:click="$dispatch('open-search')" aria-label="Search" />
                <a href="{{ route('dashboard.notifications') }}" wire:navigate aria-label="Notifications" class="relative inline-flex size-10 items-center justify-center text-white/80 hover:text-white">
                    <flux:icon.bell class="size-5" />
                    @php
                        $hasUnread = auth()->user()->unreadNotifications()->where(fn ($q) => $q->where('data->shop_id', $currentShop->id)->orWhereNull('data->shop_id'))->exists();
                    @endphp
                    <span x-data="{ on: @js($hasUnread) }" x-on:alerts-count.window="on = $event.detail.count > 0" x-show="on" @unless ($hasUnread) style="display: none" @endunless
                        class="absolute right-2 top-2 size-2 rounded-full bg-brand-light ring-2 ring-ink"></span>
                </a>
            @endif

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                @include('partials.user-menu')
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        {{-- Phones: the main pages one tap away, like an app. --}}
        @if ($currentShop)
            @php
                $tabs = [
                    ['Today', 'home', route('dashboard'), request()->routeIs('dashboard')],
                    ['Calendar', 'calendar-days', route('dashboard.calendar'), request()->routeIs('dashboard.calendar')],
                    ['Bookings', 'queue-list', route('dashboard.bookings'), request()->routeIs('dashboard.bookings')],
                    ['Clients', 'users', route('dashboard.customers'), request()->routeIs('dashboard.customers*')],
                ];
            @endphp
            <nav data-app-tabbar class="fixed inset-x-0 bottom-0 z-40 border-t border-zinc-200 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden dark:border-zinc-700 dark:bg-zinc-900/95" aria-label="Main">
                <div class="grid grid-cols-5">
                    @foreach ($tabs as [$label, $icon, $url, $current])
                        <a href="{{ $url }}" wire:navigate @if ($current) aria-current="page" @endif
                            @class(['flex flex-col items-center gap-0.5 py-2 text-[11px] font-medium',
                                'text-brand dark:text-brand-light' => $current, 'text-zinc-500 dark:text-zinc-400' => ! $current])>
                            <flux:icon :icon="$icon" :variant="$current ? 'solid' : 'outline'" class="size-6" />
                            {{ $label }}
                        </a>
                    @endforeach
                    <flux:sidebar.toggle class="!h-auto flex-col !gap-0.5 !rounded-none py-2 text-[11px] font-medium text-zinc-500 dark:text-zinc-400" icon="bars-3">
                        <span>More</span>
                    </flux:sidebar.toggle>
                </div>
            </nav>
        @endif

        <script>
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
            }
        </script>

        <flux:toast />

        @include('partials.impersonation-bar')
        @fluxScripts
    </body>
</html>
