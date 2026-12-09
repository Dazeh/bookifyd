{{-- Calendar month view: a grid of days. Click a day to open it; click a booking to see it. --}}
@php
    $tz = $cal->shop->timezone;
    $today = now($tz);
    $month = $cal->day->month;
    $byDay = $cal->periodBookings;
    $show = 3;
@endphp

<div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700" wire:loading.class="opacity-60">
    <div class="grid grid-cols-7 border-b border-zinc-200 bg-zinc-50 text-center text-xs font-medium uppercase tracking-wide text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800">
        @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $name)
            <div class="py-2">{{ $name }}</div>
        @endforeach
    </div>

    <div class="grid grid-cols-7">
        @foreach ($cal->days as $day)
            @php
                $key = $day->format('Y-m-d');
                $bookings = $byDay[$key] ?? collect();
                $inMonth = $day->month === $month;
                $isToday = $day->isSameDay($today);
            @endphp
            <div wire:key="md-{{ $key }}" @class([
                'group relative min-h-28 border-b border-r border-zinc-200 p-1.5 dark:border-zinc-700 [&:nth-child(7n)]:border-r-0',
                'bg-zinc-50/70 dark:bg-zinc-900/40' => ! $inMonth,
            ])>
                <button type="button" wire:click="showDay('{{ $key }}')" class="absolute inset-0 hover:bg-violet-50/60 dark:hover:bg-violet-500/5" aria-label="Open {{ $day->format('l j F') }}"></button>

                <div class="relative flex items-center justify-between">
                    <span @class(['flex size-6 items-center justify-center rounded-full text-xs font-semibold',
                        'bg-brand text-white' => $isToday,
                        'text-zinc-800 dark:text-zinc-200' => ! $isToday && $inMonth,
                        'text-zinc-400' => ! $isToday && ! $inMonth])>{{ $day->format('j') }}</span>
                    @if ($bookings->count())
                        <span class="pr-1 text-[11px] text-zinc-500">{{ $bookings->count() }}</span>
                    @endif
                </div>

                <div class="relative mt-1 space-y-0.5">
                    @foreach ($bookings->take($show) as $booking)
                        <button type="button" wire:key="mb-{{ $booking->id }}" wire:click="select({{ $booking->id }})"
                            @class(['flex w-full items-center gap-1.5 truncate rounded px-1 py-0.5 text-left text-[11px] hover:bg-zinc-100 dark:hover:bg-zinc-800',
                                'opacity-60' => in_array($booking->status, [\App\Enums\BookingStatus::Completed, \App\Enums\BookingStatus::NoShow])])
                            title="{{ $booking->localStart()->format('H:i') }} {{ $booking->customer->name }} · {{ $booking->serviceSummary() }} with {{ $booking->staff->name }}">
                            <span class="size-2 shrink-0 rounded-full" style="background: {{ $booking->staff->color }}"></span>
                            <span class="tabular-nums text-zinc-500">{{ $booking->localStart()->format('H:i') }}</span>
                            <span class="truncate text-zinc-800 dark:text-zinc-200">{{ $booking->customer->name }}</span>
                        </button>
                    @endforeach
                    @if ($bookings->count() > $show)
                        <button type="button" wire:click="showDay('{{ $key }}')" class="px-1 text-[11px] font-medium text-brand hover:underline dark:text-brand-light">+{{ $bookings->count() - $show }} more</button>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
