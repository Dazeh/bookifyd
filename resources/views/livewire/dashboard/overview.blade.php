<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\BookingService;
use App\Support\CurrentShop;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Overview')] class extends Component {
    /** Staff see their own diary here, unless the shop lets them see everyone's; managers always do. */
    private function myStaffId(): ?int
    {
        return CurrentShop::onlyStaffId();
    }

    /** Quick actions from Today: done, no-show, or undo. */
    public function mark(int $id, string $status, BookingService $bookings): void
    {
        abort_unless(in_array($status, ['completed', 'no_show', 'confirmed'], true), 422);

        $booking = Booking::where('shop_id', CurrentShop::getOrFail()->id)->findOrFail($id);
        abort_if(($mine = $this->myStaffId()) !== null && $booking->staff_id !== $mine, 403);
        abort_if($booking->status === BookingStatus::Cancelled, 422);

        $bookings->setStatus($booking, BookingStatus::from($status));
        Flux::toast(text: match ($status) {
            'completed' => $booking->customer->name.' marked as done.',
            'no_show' => $booking->customer->name.' marked as a no-show.',
            default => 'Back to confirmed.',
        });
    }

    public function with(): array
    {
        $shop = CurrentShop::getOrFail();
        $tz = $shop->timezone;
        $today = CarbonImmutable::now($tz)->startOfDay();
        $weekStart = $today->startOfWeek();
        $monthStart = $today->startOfMonth();

        $mine = $this->myStaffId();
        $onlyMine = $mine !== null;

        $active = [BookingStatus::Confirmed->value, BookingStatus::Completed->value];
        $range = fn ($from, $to) => Booking::where('shop_id', $shop->id)->whereIn('status', $active)->whereBetween('starts_at', [$from->utc(), $to->utc()])
            ->when($onlyMine, fn ($q) => $q->where('staff_id', $mine));

        $today_ = Booking::with('customer', 'service', 'extras', 'staff')
            ->where('shop_id', $shop->id)
            ->where('status', '!=', BookingStatus::Cancelled)
            ->where(fn ($q) => $q->where('status', '!=', BookingStatus::PendingPayment)->orWhere('hold_expires_at', '>', now()))
            ->whereBetween('starts_at', [$today->utc(), $today->endOfDay()->utc()])
            ->when($onlyMine, fn ($q) => $q->where('staff_id', $mine))
            ->orderBy('starts_at')
            ->get();
        $noShows = $today_->isEmpty() ? collect() : Booking::whereIn('customer_id', $today_->pluck('customer_id'))
            ->where('status', BookingStatus::NoShow)->selectRaw('customer_id, count(*) as total')->groupBy('customer_id')->pluck('total', 'customer_id');

        return [
            'shop' => $shop,
            'stats' => [
                ['Today', $range($today, $today->endOfDay())->count(), 'appointments'],
                ['This week', $range($weekStart, $weekStart->endOfWeek())->count(), 'appointments'],
                ['Revenue this month', $shop->formatMoney((int) $range($monthStart, $monthStart->endOfMonth())->sum('price')), $onlyMine ? 'your booked value' : 'booked value'],
                ['New clients', $shop->customers()->where('created_at', '>=', $monthStart->utc())
                    ->when($onlyMine, fn ($q) => $q->whereHas('bookings', fn ($b) => $b->where('staff_id', $mine)))->count(), 'this month'],
            ],
            'today' => $today_,
            'onlyMine' => (bool) $onlyMine,
            'noShows' => $noShows,
            'nextId' => $today_->first(fn ($b) => $b->isActive() && $b->ends_at->isFuture())?->id,
            'upcoming' => Booking::with('customer', 'service', 'extras', 'staff')
                ->where('shop_id', $shop->id)
                ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::PendingPayment])
                ->where('starts_at', '>=', $today->endOfDay()->utc())
                ->when($onlyMine, fn ($q) => $q->where('staff_id', $mine))
                ->orderBy('starts_at')
                ->limit(8)
                ->get(),
            'checklist' => CurrentShop::canManage() ? [
                ['Add your services', $shop->services()->exists(), route('dashboard.services')],
                ['Add your team', $shop->staff()->exists(), route('dashboard.staff')],
                ['Set opening hours', $shop->openingHours()->exists(), route('dashboard.hours')],
                // Only needed to take deposits, so it doesn't hold the checklist open; ticked only once Stripe really is connected.
                ['Connect Stripe to take deposits', (bool) $shop->stripe_charges_enabled, route('dashboard.settings').'#payments', 'optional' => true],
                ['Make your website live', $shop->is_published, route('dashboard.website')],
            ] : [],
        ];
    }
}; ?>

<div class="space-y-8">
    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
    @endif

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ $shop->name }}</flux:heading>
            <flux:subheading>{{ now($shop->timezone)->format('l j F') }}</flux:subheading>
        </div>
        <div class="flex gap-2">
            <x-copy-button icon="link" :text="$shop->bookingUrl()" label="Copy booking link" />
            <flux:button variant="primary" icon="calendar-days" :href="route('dashboard.calendar')" wire:navigate>Open calendar</flux:button>
        </div>
    </div>

    @include('partials.install-app')

    @php $remaining = collect($checklist)->reject(fn ($c) => $c[1] || ($c['optional'] ?? false)); @endphp
    @if ($remaining->isNotEmpty())
        <div class="rounded-xl border border-violet-200 bg-violet-50 p-5 dark:border-violet-900 dark:bg-violet-950/30">
            <h2 class="font-semibold">Get ready to take bookings</h2>
            <ul class="mt-3 space-y-2 text-sm">
                @foreach ($checklist as $item)
                    @php [$label, $done, $url] = $item; @endphp
                    <li class="flex items-center gap-2">
                        @if ($done)
                            <flux:icon.check-circle variant="solid" class="size-5 text-green-500" />
                            <span class="text-zinc-500 line-through">{{ $label }}</span>
                        @else
                            <flux:icon.minus-circle class="size-5 text-zinc-400" />
                            <a href="{{ $url }}" class="font-medium underline" wire:navigate>{{ $label }}</a>
                            @if ($item['optional'] ?? false)
                                <span class="text-xs text-zinc-500">optional</span>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- A one-off tip, once the site is live: a "Book online" button on their Google listing. Hidden for good once dismissed (in this browser). --}}
    @if ($shop->is_published && CurrentShop::canManage())
        <div x-data="{ hidden: localStorage.getItem('google-tip-{{ $shop->id }}') === '1' }" x-show="! hidden" x-cloak
            class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <div class="flex items-start gap-3">
                <flux:icon.map-pin class="mt-0.5 size-5 shrink-0 text-violet-500" />
                <div class="min-w-0 flex-1">
                    <h2 class="font-semibold">Get booked from Google</h2>
                    <flux:text class="text-sm">Add a free "Book online" button to your listing on Google Search and Maps. It takes two minutes.</flux:text>
                    <details class="group mt-3">
                        <summary class="cursor-pointer list-none text-sm font-medium text-violet-600 hover:underline dark:text-violet-400">Show me how</summary>
                        <x-google-booking-guide :shop="$shop" class="mt-3" />
                    </details>
                </div>
                <flux:button size="sm" variant="ghost" icon="x-mark" aria-label="Dismiss" title="Done, or not for me"
                    x-on:click="hidden = true; localStorage.setItem('google-tip-{{ $shop->id }}', '1')" />
            </div>
        </div>
    @endif

    {{-- Today: the day at a glance, with one-tap actions (made for a phone between appointments). --}}
    <div>
        <div class="mb-3 flex items-center justify-between">
            <flux:heading size="lg">Today <span class="font-normal text-zinc-500">· {{ $today->count() }} {{ Str::plural('appointment', $today->count()) }}</span></flux:heading>
            <flux:link :href="route('dashboard.calendar')" wire:navigate>Calendar</flux:link>
        </div>
        <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @forelse ($today as $booking)
                @php
                    $started = $booking->starts_at->isPast();
                    $isNext = $booking->id === $nextId;
                    $missed = $noShows[$booking->customer_id] ?? 0;
                @endphp
                <div wire:key="today-{{ $booking->id }}" @class(['flex flex-wrap items-center gap-x-4 gap-y-3 p-4', 'bg-violet-50 dark:bg-violet-500/10' => $isNext, 'opacity-60' => ! $booking->isActive()])>
                    <div class="w-14 shrink-0 text-sm">
                        <div class="font-semibold tabular-nums">{{ $booking->localStart()->format('H:i') }}</div>
                        <div class="text-xs text-zinc-500">{{ $booking->durationMinutes() }} min</div>
                    </div>
                    <span class="size-2.5 shrink-0 rounded-full" style="background: {{ $booking->staff->color }}"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('dashboard.customers.show', $booking->customer) }}" class="font-medium hover:underline" wire:navigate>{{ $booking->customer->name }}</a>
                            @if ($isNext) <flux:badge size="sm" color="violet">Up next</flux:badge> @endif
                            @if ($missed) <flux:badge size="sm" color="red">{{ $missed }} no-show{{ $missed > 1 ? 's' : '' }} before</flux:badge> @endif
                        </div>
                        <div class="truncate text-sm text-zinc-500">{{ $booking->serviceSummary() }}{{ $onlyMine ? '' : ' · '.$booking->staff->name }}</div>
                        @if ($booking->customer_notes)
                            <div class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">“{{ Str::limit($booking->customer_notes, 120) }}”</div>
                        @endif
                        @if ($booking->photos)
                            <div class="mt-1 flex gap-1.5">
                                @foreach ($booking->photos as $i => $path)
                                    <a href="{{ \App\Support\BookingPhotos::url($booking, $i) }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-md border border-zinc-200 dark:border-zinc-700">
                                        <img src="{{ \App\Support\BookingPhotos::url($booking, $i) }}" alt="Photo {{ $i + 1 }} from {{ $booking->customer->name }}" loading="lazy" class="size-10 object-cover" />
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <div class="flex w-full items-center gap-2 sm:w-auto">
                        @if ($booking->customer->phone)
                            <flux:button size="sm" icon="phone" :href="'tel:'.$booking->customer->phone" aria-label="Call {{ $booking->customer->name }}" />
                        @endif
                        @if ($booking->status === BookingStatus::Confirmed)
                            <flux:button size="sm" variant="primary" icon="check" wire:click="mark({{ $booking->id }}, 'completed')" class="flex-1 sm:flex-none">Done</flux:button>
                            @if ($started)
                                <flux:button size="sm" icon="user-minus" wire:click="mark({{ $booking->id }}, 'no_show')" wire:confirm="Mark {{ $booking->customer->name }} as a no-show?" class="flex-1 sm:flex-none">No-show</flux:button>
                            @endif
                        @elseif (in_array($booking->status, [BookingStatus::Completed, BookingStatus::NoShow]))
                            <flux:badge size="sm" :color="$booking->status->color()">{{ $booking->status->label() }}</flux:badge>
                            <flux:button size="sm" variant="ghost" wire:click="mark({{ $booking->id }}, 'confirmed')">Undo</flux:button>
                        @else
                            <flux:badge size="sm" :color="$booking->status->color()">{{ $booking->status->label() }}</flux:badge>
                        @endif
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-sm text-zinc-500">Nothing booked today.</div>
            @endforelse
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($stats as [$label, $value, $hint])
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">{{ $label }}</div>
                <div class="mt-1 text-3xl font-semibold tabular-nums">{{ $value }}</div>
                <div class="text-xs text-zinc-500">{{ $hint }}</div>
            </div>
        @endforeach
    </div>

    <div>
        <div class="mb-3 flex items-center justify-between">
            <flux:heading size="lg">Coming up</flux:heading>
            <flux:link :href="route('dashboard.bookings')" wire:navigate>View all</flux:link>
        </div>
        <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @forelse ($upcoming as $booking)
                <div class="flex items-center gap-4 p-4" wire:key="up-{{ $booking->id }}">
                    <div class="w-24 shrink-0 text-sm">
                        <div class="font-semibold">{{ $booking->localStart()->isToday() ? 'Today' : $booking->localStart()->format('D j M') }}</div>
                        <div class="text-zinc-500">{{ $booking->localStart()->format('H:i') }}</div>
                    </div>
                    <span class="size-2.5 shrink-0 rounded-full" style="background: {{ $booking->staff->color }}"></span>
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('dashboard.customers.show', $booking->customer) }}" class="font-medium hover:underline" wire:navigate>{{ $booking->customer->name }}</a>
                        <div class="text-sm text-zinc-500">{{ $booking->serviceSummary() }} · {{ $booking->staff->name }}</div>
                    </div>
                    <flux:badge size="sm" :color="$booking->status->color()">{{ $booking->status->label() }}</flux:badge>
                </div>
            @empty
                <div class="p-8 text-center text-sm text-zinc-500">Nothing booked after today yet. Share your booking link to get started.</div>
            @endforelse
        </div>
    </div>
</div>
