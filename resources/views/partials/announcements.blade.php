{{-- Platform announcements (admin → Announcements) at the top of the shop dashboard. Dismissed ones stay hidden in this browser. --}}
@php($announcementShop = \App\Support\CurrentShop::get())
@if ($announcementShop)
    @foreach (\App\Models\Announcement::for($announcementShop, auth()->user()) as $announcement)
        <div x-data="{ key: 'announcement-dismissed-{{ $announcement->id }}', shown: true }" x-init="shown = ! localStorage.getItem(key)" x-show="shown" x-cloak class="mb-6">
            <flux:callout :variant="$announcement->level === 'warning' ? 'warning' : ($announcement->level === 'success' ? 'success' : 'secondary')"
                :icon="$announcement->level === 'warning' ? 'exclamation-triangle' : ($announcement->level === 'success' ? 'sparkles' : 'megaphone')">
                <flux:callout.heading>{{ $announcement->title }}</flux:callout.heading>
                @if ($announcement->body || $announcement->link_url)
                    <flux:callout.text>
                        {{ $announcement->body }}
                        @if ($announcement->link_url)
                            <flux:link :href="$announcement->link_url" target="_blank">{{ $announcement->link_text ?: 'Find out more' }}</flux:link>
                        @endif
                    </flux:callout.text>
                @endif
                <x-slot name="controls">
                    <flux:button icon="x-mark" variant="ghost" size="sm" x-on:click="localStorage.setItem(key, 1); shown = false" aria-label="Dismiss" />
                </x-slot>
            </flux:callout>
        </div>
    @endforeach
@endif
