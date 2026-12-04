<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky stashable class="border-r border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

            <a href="{{ route('admin.overview') }}" class="flex justify-center py-1" wire:navigate>
                <x-app-logo />
            </a>

            <flux:badge color="red" size="sm" icon="shield-check" class="self-center">Platform admin</flux:badge>

            <flux:navlist variant="outline">
                <flux:navlist.group heading="Platform" class="grid">
                    <flux:navlist.item icon="home" :href="route('admin.overview')" :current="request()->routeIs('admin.overview')" wire:navigate>Overview</flux:navlist.item>
                    <flux:navlist.item icon="chart-bar" :href="route('admin.insights')" :current="request()->routeIs('admin.insights')" wire:navigate>Insights</flux:navlist.item>
                    <flux:navlist.item icon="building-storefront" :href="route('admin.shops')" :current="request()->routeIs('admin.shops*')" wire:navigate>Shops</flux:navlist.item>
                    <flux:navlist.item icon="users" :href="route('admin.users')" :current="request()->routeIs('admin.users*')" wire:navigate>Users</flux:navlist.item>
                    <flux:navlist.item icon="currency-pound" :href="route('admin.pricing')" :current="request()->routeIs('admin.pricing')" wire:navigate>Plans & pricing</flux:navlist.item>
                </flux:navlist.group>
            </flux:navlist>

            <flux:spacer />

            <flux:navlist variant="outline">
                <flux:navlist.item icon="arrow-uturn-left" :href="\App\Support\CurrentShop::get() ? route('dashboard') : route('my-bookings')">Back to the app</flux:navlist.item>
            </flux:navlist>

            <flux:dropdown position="bottom" align="start">
                <flux:profile :name="auth()->user()->name" :initials="auth()->user()->initials()" icon-trailing="chevrons-up-down" />
                @include('partials.user-menu')
            </flux:dropdown>
        </flux:sidebar>

        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />
            <flux:spacer />
            <flux:dropdown position="top" align="end">
                <flux:profile :initials="auth()->user()->initials()" icon-trailing="chevron-down" />
                @include('partials.user-menu')
            </flux:dropdown>
        </flux:header>

        <flux:main>
            {{ $slot }}
        </flux:main>

        <flux:toast />

        @fluxScripts
    </body>
</html>
