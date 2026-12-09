@php
    $unreadAlerts = auth()->user()->unreadNotifications()
        ->where(fn ($q) => $q->where('data->shop_id', $shop->id)->orWhereNull('data->shop_id'))->count();
@endphp
{{-- Across the top of the dashboard on bigger screens: search, and the things people reach for most. Phones get the search from the header. --}}
<div class="sticky top-0 z-30 -mx-6 -mt-6 mb-6 hidden items-center gap-3 border-b border-zinc-200 bg-white/90 px-6 py-3 backdrop-blur lg:-mx-8 lg:-mt-8 lg:mb-8 lg:flex lg:px-8 dark:border-zinc-700 dark:bg-zinc-800/90">
    <div class="w-full max-w-md">
        <livewire:dashboard.search />
    </div>

    <flux:spacer />

    <flux:button size="sm" variant="primary" icon="plus" :href="route('dashboard.calendar', ['new' => 1])" wire:navigate>New booking</flux:button>
    <div x-data="{ copied: false }" class="contents">
        <flux:tooltip content="Copy your booking link">
            <flux:button size="sm" variant="ghost" aria-label="Copy your booking link"
                x-on:click="navigator.clipboard?.writeText({{ \Illuminate\Support\Js::from($shop->bookingUrl()) }}).then(() => { copied = true; setTimeout(() => copied = false, 2000) }, () => window.prompt('Copy this link:', {{ \Illuminate\Support\Js::from($shop->bookingUrl()) }})) ?? window.prompt('Copy this link:', {{ \Illuminate\Support\Js::from($shop->bookingUrl()) }})">
                <flux:icon.link variant="mini" class="size-4" x-show="! copied" />
                <flux:icon.check variant="mini" class="size-4 text-green-600" x-show="copied" x-cloak />
            </flux:button>
        </flux:tooltip>
    </div>
    <flux:tooltip content="View your website">
        <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="$shop->bookingUrl()" target="_blank" aria-label="View your website" />
    </flux:tooltip>
    <flux:tooltip content="Help & support">
        <flux:button size="sm" variant="ghost" icon="lifebuoy" :href="route('dashboard.support')" wire:navigate aria-label="Help & support" />
    </flux:tooltip>
    <flux:tooltip content="Notifications">
        <a href="{{ route('dashboard.notifications') }}" wire:navigate aria-label="Notifications"
            x-data="{ unread: {{ $unreadAlerts }} }" x-on:alerts-count.window="unread = $event.detail.count"
            class="relative inline-flex size-8 items-center justify-center rounded-lg text-zinc-500 hover:bg-zinc-100 hover:text-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-white">
            <flux:icon.bell variant="mini" class="size-5" />
            <span x-show="unread > 0" x-text="unread > 9 ? '9+' : unread" @if (! $unreadAlerts) style="display: none" @endif
                class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-brand px-1 text-[10px] font-semibold leading-none text-white">{{ $unreadAlerts > 9 ? '9+' : $unreadAlerts }}</span>
            <span class="sr-only">{{ $unreadAlerts ? $unreadAlerts.' unread' : '' }}</span>
        </a>
    </flux:tooltip>
</div>
