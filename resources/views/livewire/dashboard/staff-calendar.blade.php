<?php

use App\Models\Staff;
use App\Services\CalendarSync;
use App\Support\CurrentShop;
use Flux\Flux;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/**
 * Two-way calendar link for one team member: their own calendar's busy times block online
 * booking, and their bookings appear in their own calendar. Managers can set it up for anyone;
 * staff for themselves (it's their private calendar address).
 */
new class extends Component {
    #[Locked]
    public int $staffId;

    public string $feedUrl = '';

    #[Computed]
    public function staff(): Staff
    {
        $staff = Staff::with('shop')->findOrFail($this->staffId);
        abort_unless($staff->shop_id === CurrentShop::getOrFail()->id
            && (CurrentShop::canManage() || $staff->user_id === auth()->id()), 403);

        return $staff;
    }

    public function connect(CalendarSync $sync): void
    {
        $url = CalendarSync::normaliseUrl($this->feedUrl);
        if ($problem = CalendarSync::problemWith($url)) {
            $this->addError('feedUrl', $problem);

            return;
        }
        if (strlen($url) > 2000) {
            $this->addError('feedUrl', 'That address is too long.');

            return;
        }

        $staff = $this->staff;
        $staff->forceFill(['calendar_feed_url' => $url, 'calendar_sync_error' => null, 'calendar_synced_at' => null])->save();
        $found = $sync->sync($staff->refresh());

        $this->feedUrl = '';
        unset($this->staff);

        if ($this->staff->calendar_sync_error) {
            $this->addError('feedUrl', $this->staff->calendar_sync_error);
        } else {
            Flux::toast(variant: 'success', text: "Calendar connected. {$found} busy ".Str::plural('time', $found).' found.');
        }
    }

    public function syncNow(CalendarSync $sync): void
    {
        $found = $sync->sync($this->staff);
        unset($this->staff);

        $this->staff->calendar_sync_error
            ? Flux::toast(variant: 'danger', text: $this->staff->calendar_sync_error)
            : Flux::toast(variant: 'success', text: "Up to date. {$found} busy ".Str::plural('time', $found).' found.');
    }

    public function disconnect(): void
    {
        $staff = $this->staff;
        $staff->busyTimes()->delete();
        $staff->forceFill(['calendar_feed_url' => null, 'calendar_synced_at' => null, 'calendar_sync_error' => null])->save();
        unset($this->staff);
        Flux::toast(text: 'Calendar disconnected.');
    }

    /** A new private address for the bookings feed: the old one stops working. */
    public function resetFeed(): void
    {
        $this->staff->forceFill(['calendar_token' => Str::random(40)])->save();
        unset($this->staff);
        Flux::toast(text: 'New address made. Subscribe again with the new one; the old one has stopped working.');
    }
}; ?>

@php
    $staff = $this->staff;
    $connected = filled($staff->calendar_feed_url);
    $feed = $staff->bookingsFeedUrl();
    $webcal = preg_replace('#^https?://#', 'webcal://', $feed);
    $own = $staff->user_id === auth()->id();
    $upcomingBusy = $connected ? $staff->busyTimes()->where('ends_at', '>', now())->count() : 0;
@endphp

<div class="space-y-6">
    {{-- In: their calendar blocks online booking --}}
    <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="font-medium">Block busy times from {{ $own ? 'your' : 'their' }} own calendar</div>
                <flux:text class="mt-1 text-sm">Appointments, school runs, the dentist: anything in {{ $own ? 'your' : $staff->name.'\'s' }} Google, Apple or Outlook calendar stops clients booking that time. Checked every 15 minutes.</flux:text>
            </div>
            @if ($connected)
                <flux:badge :color="$staff->calendar_sync_error ? 'amber' : 'green'" :icon="$staff->calendar_sync_error ? 'exclamation-triangle' : 'check-circle'">
                    {{ $staff->calendar_sync_error ? 'Needs attention' : 'Connected' }}
                </flux:badge>
            @endif
        </div>

        @if ($connected)
            <div class="mt-4 space-y-3 text-sm">
                @if ($staff->calendar_sync_error)
                    <flux:callout variant="warning" icon="exclamation-triangle" :heading="$staff->calendar_sync_error" />
                @endif
                <p class="text-zinc-600 dark:text-zinc-300">
                    @if ($staff->calendar_synced_at)
                        Last checked {{ $staff->calendar_synced_at->diffForHumans() }}. {{ $upcomingBusy }} busy {{ Str::plural('time', $upcomingBusy) }} coming up {{ $upcomingBusy ? 'are' : 'is' }} blocked; they show as “Busy (own calendar)” in the calendar.
                    @else
                        Not read yet.
                    @endif
                </p>
                <div class="flex flex-wrap gap-2">
                    <flux:button size="sm" icon="arrow-path" wire:click="syncNow">Check now</flux:button>
                    <flux:button size="sm" variant="ghost" wire:click="disconnect" wire:confirm="Stop reading this calendar? Its busy times will no longer block bookings.">Disconnect</flux:button>
                </div>
            </div>
        @else
            <form wire:submit="connect" class="mt-4 space-y-3">
                <flux:input wire:model="feedUrl" label="Private calendar address" placeholder="https://calendar.google.com/calendar/ical/…/basic.ics" autocomplete="off" />
                <flux:button type="submit" size="sm" variant="primary" icon="link">Connect calendar</flux:button>
            </form>

            <details class="mt-4 text-sm">
                <summary class="cursor-pointer font-medium text-violet-600 dark:text-violet-400">Where do I find this address?</summary>
                <div class="mt-3 space-y-3 text-zinc-600 dark:text-zinc-300">
                    <p><strong>Google Calendar</strong> (on a computer): Settings ⚙ → click the calendar's name on the left → <em>Integrate calendar</em> → copy <em>Secret address in iCal format</em>.</p>
                    <p><strong>Outlook</strong>: Settings → Calendar → Shared calendars → <em>Publish a calendar</em> → choose “Can view when I'm busy” → Publish → copy the <em>ICS</em> link.</p>
                    <p><strong>Apple iCloud</strong>: in the Calendar app, share the calendar as a <em>Public Calendar</em> and copy the link (it starts with webcal://). Only the times are used; nothing else is shown to clients.</p>
                    <p class="text-xs text-zinc-500">The address is kept encrypted and only used to read busy times. Events marked “Free”, and all-day events like birthdays (which calendars mark as free), don't block anything.</p>
                </div>
            </details>
        @endif
    </div>

    {{-- Out: their bookings appear in their calendar --}}
    <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <div class="font-medium">See {{ $own ? 'your' : 'their' }} bookings in {{ $own ? 'your' : 'their' }} own calendar</div>
        <flux:text class="mt-1 text-sm">Subscribe once and every booking for {{ $own ? 'you' : $staff->name }} appears in {{ $own ? 'your' : 'their' }} phone's calendar, with the client's name and number. Calendar apps check for changes every few hours (Google can take up to a day).</flux:text>

        <div class="mt-4 flex flex-wrap gap-2">
            <flux:button size="sm" icon="plus" :href="'https://calendar.google.com/calendar/r?cid='.urlencode($webcal)" target="_blank">Add to Google Calendar</flux:button>
            <flux:button size="sm" icon="device-phone-mobile" :href="$webcal">Add to Apple or Outlook</flux:button>
            <x-copy-button icon="clipboard" :text="$feed" label="Copy address" size="sm" />
        </div>
        <flux:text class="mt-3 text-xs">
            This address is private: anyone with it can see these bookings. If it's been shared by mistake,
            <button type="button" wire:click="resetFeed" wire:confirm="Make a new address? The old one stops working, so anyone subscribed will need to add the new one." class="underline hover:text-zinc-800 dark:hover:text-white">make a new one</button>.
        </flux:text>
    </div>
</div>
