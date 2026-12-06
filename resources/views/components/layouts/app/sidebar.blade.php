@php
    $currentShop = \App\Support\CurrentShop::get();
    $canManage = \App\Support\CurrentShop::canManage();
    $otherShops = $currentShop ? auth()->user()->accessibleShops()->whereKeyNot($currentShop->id)->get() : collect();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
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
                            <flux:navlist.item icon="scissors" :href="route('dashboard.services')" :current="request()->routeIs('dashboard.services')" wire:navigate>Services</flux:navlist.item>
                            <flux:navlist.item icon="user-group" :href="route('dashboard.staff')" :current="request()->routeIs('dashboard.staff*')" wire:navigate>Team</flux:navlist.item>
                            <flux:navlist.item icon="clock" :href="route('dashboard.hours')" :current="request()->routeIs('dashboard.hours')" wire:navigate>Opening hours</flux:navlist.item>
                            <flux:navlist.item icon="paint-brush" :href="route('dashboard.website')" :current="request()->routeIs('dashboard.website')" wire:navigate>Website</flux:navlist.item>
                            <flux:navlist.item icon="cog-6-tooth" :href="route('dashboard.settings')" :current="request()->routeIs('dashboard.settings')" wire:navigate>Settings</flux:navlist.item>
                            @if ($currentShop->owner_id === auth()->id() && $currentShop->billingState() !== 'free')
                                <flux:navlist.item icon="credit-card" :href="route('dashboard.billing')" :current="request()->routeIs('dashboard.billing')" wire:navigate>Billing</flux:navlist.item>
                            @endif
                        </flux:navlist.group>
                    @endif
                </flux:navlist>
            @else
                <flux:navlist variant="outline">
                    <flux:navlist.group heading="Account" class="grid">
                        <flux:navlist.item icon="calendar" :href="route('my-bookings')" :current="request()->routeIs('my-bookings')" wire:navigate>My bookings</flux:navlist.item>
                        <flux:navlist.item icon="magnifying-glass" :href="route('explore')" wire:navigate>Find a salon</flux:navlist.item>
                        <flux:navlist.item icon="building-storefront" :href="route('shop.create')" :current="request()->routeIs('shop.create')" wire:navigate>List your business</flux:navlist.item>
                    </flux:navlist.group>
                </flux:navlist>
            @endif

            <flux:spacer />

            @if ($currentShop)
                <flux:navlist variant="outline">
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
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                @include('partials.user-menu')
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        <flux:toast />

        @include('partials.impersonation-bar')
        @fluxScripts
    </body>
</html>
