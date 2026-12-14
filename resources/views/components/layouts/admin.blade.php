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

            <flux:badge color="red" size="sm" icon="shield-check" class="self-center">{{ auth()->user()->adminRoleLabel() }}</flux:badge>

            @php($me = auth()->user())
            @php($openReports = \App\Models\ShopReport::where('status', 'open')->count())
            @php($openTickets = \App\Models\SupportTicket::where('status', 'open')->count())
            <flux:navlist variant="outline">
                <flux:navlist.group heading="Platform" class="grid">
                    <flux:navlist.item icon="home" :href="route('admin.overview')" :current="request()->routeIs('admin.overview')" wire:navigate>Overview</flux:navlist.item>
                    <flux:navlist.item icon="arrow-trending-up" :href="route('admin.growth')" :current="request()->routeIs('admin.growth')" wire:navigate>Growth</flux:navlist.item>
                    <flux:navlist.item icon="chart-bar" :href="route('admin.insights')" :current="request()->routeIs('admin.insights')" wire:navigate>Insights</flux:navlist.item>
                </flux:navlist.group>

                <flux:navlist.group heading="Businesses" class="grid">
                    <flux:navlist.item icon="building-storefront" :href="route('admin.shops')" :current="request()->routeIs('admin.shops', 'admin.shops.show')" wire:navigate>Shops</flux:navlist.item>
                    <flux:navlist.item icon="heart" :href="route('admin.shop-health')" :current="request()->routeIs('admin.shop-health')" wire:navigate>Shop health</flux:navlist.item>
                    <flux:navlist.item icon="flag" :href="route('admin.review')" :current="request()->routeIs('admin.review')" :badge="$openReports ?: null" wire:navigate>Review</flux:navlist.item>
                    <flux:navlist.item icon="calendar-days" :href="route('admin.bookings')" :current="request()->routeIs('admin.bookings')" wire:navigate>Bookings</flux:navlist.item>
                </flux:navlist.group>

                <flux:navlist.group heading="People" class="grid">
                    <flux:navlist.item icon="users" :href="route('admin.users')" :current="request()->routeIs('admin.users*')" wire:navigate>Users</flux:navlist.item>
                    <flux:navlist.item icon="lifebuoy" :href="route('admin.tickets')" :current="request()->routeIs('admin.tickets*')" :badge="$openTickets ?: null" wire:navigate>Tickets</flux:navlist.item>
                    <flux:navlist.item icon="envelope" :href="route('admin.emails')" :current="request()->routeIs('admin.emails')" wire:navigate>Email log</flux:navlist.item>
                    <flux:navlist.item icon="chat-bubble-left-ellipsis" :href="route('admin.texts')" :current="request()->routeIs('admin.texts')" wire:navigate>Texts</flux:navlist.item>
                    @if ($me->isAdminOwner())
                        <flux:navlist.item icon="megaphone" :href="route('admin.announcements')" :current="request()->routeIs('admin.announcements')" wire:navigate>Announcements</flux:navlist.item>
                        <flux:navlist.item icon="map-pin" :href="route('admin.campaigns')" :current="request()->routeIs('admin.campaigns')" wire:navigate>Campaign pages</flux:navlist.item>
                        <flux:navlist.item icon="paper-airplane" :href="route('admin.broadcasts')" :current="request()->routeIs('admin.broadcasts')" wire:navigate>Email owners</flux:navlist.item>
                    @endif
                </flux:navlist.group>

                <flux:navlist.group heading="System" class="grid">
                    <flux:navlist.item icon="server-stack" :href="route('admin.system')" :current="request()->routeIs('admin.system')" wire:navigate>System health</flux:navlist.item>
                    <flux:navlist.item icon="clipboard-document-list" :href="route('admin.activity')" :current="request()->routeIs('admin.activity')" wire:navigate>Activity log</flux:navlist.item>
                    @if ($me->isAdminOwner())
                        <flux:navlist.item icon="currency-pound" :href="route('admin.pricing')" :current="request()->routeIs('admin.pricing')" wire:navigate>Plans & pricing</flux:navlist.item>
                        <flux:navlist.item icon="tag" :href="route('admin.business-types')" :current="request()->routeIs('admin.business-types')" wire:navigate>Business types</flux:navlist.item>
                        <flux:navlist.item icon="cog-6-tooth" :href="route('admin.settings')" :current="request()->routeIs('admin.settings')" wire:navigate>Settings</flux:navlist.item>
                    @endif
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

        {{-- Kept alive across pages, so it keeps checking for messages from shops. --}}
        @persist('admin-live-messages')
            <livewire:admin.live-messages />
        @endpersist

        @fluxScripts
    </body>
</html>
