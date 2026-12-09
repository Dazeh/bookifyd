{{-- Calendar week view: a column per day, everyone's bookings in one place, coloured by team member. --}}
@php
    [$weekStart, $weekEnd] = $cal->weekRange;
    $px = $cal::PX_PER_MIN;
    $tz = $cal->shop->timezone;
    $now = now($tz);
    $height = ($weekEnd - $weekStart) * $px;
    $layout = $cal->weekLayout;
    $showTeam = $cal->columns->count() > 1;
@endphp

<div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
    <div class="flex min-w-[56rem]" wire:loading.class="opacity-60">
        {{-- Time gutter --}}
        <div class="sticky left-0 z-20 w-16 shrink-0 border-r border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <div class="h-14 border-b border-zinc-200 dark:border-zinc-700"></div>
            <div class="relative" style="height: {{ $height }}px">
                @for ($m = $weekStart; $m < $weekEnd; $m += 60)
                    <div class="absolute right-2 -translate-y-2 text-xs text-zinc-500" style="top: {{ ($m - $weekStart) * $px }}px">{{ sprintf('%02d:00', intdiv($m, 60)) }}</div>
                @endfor
            </div>
        </div>

        @foreach ($cal->days as $day)
            @php
                $key = $day->format('Y-m-d');
                $isToday = $day->isSameDay($now);
                $count = count($layout[$key] ?? []);
            @endphp
            <div class="min-w-0 flex-1 border-r border-zinc-200 last:border-r-0 dark:border-zinc-700" wire:key="wk-{{ $key }}">
                <button type="button" wire:click="showDay('{{ $key }}')"
                    class="sticky top-0 z-10 flex h-14 w-full flex-col items-center justify-center border-b border-zinc-200 bg-white hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:bg-zinc-800"
                    title="Open {{ $day->format('l j F') }}">
                    <span class="text-xs uppercase tracking-wide {{ $isToday ? 'font-semibold text-brand dark:text-brand-light' : 'text-zinc-500' }}">{{ $day->format('D') }}</span>
                    <span class="flex items-center gap-1.5">
                        <span @class(['flex size-7 items-center justify-center rounded-full text-sm font-semibold', 'bg-brand text-white' => $isToday])>{{ $day->format('j') }}</span>
                        @if ($count)
                            <span class="text-xs text-zinc-500">{{ $count }}</span>
                        @endif
                    </span>
                </button>

                <div @class(['relative', 'bg-brand/[0.03]' => $isToday]) style="height: {{ $height }}px"
                    data-drop-col data-date="{{ $key }}" data-start="{{ $weekStart }}" data-end="{{ $weekEnd }}" data-px="{{ $px }}">
                    {{-- Empty times: click to book --}}
                    @for ($m = $weekStart; $m < $weekEnd; $m += 30)
                        <button type="button" wire:click="openNewOn('{{ $key }}', '{{ sprintf('%02d:%02d', intdiv($m, 60), $m % 60) }}')"
                            class="absolute inset-x-0 border-t {{ $m % 60 === 0 ? 'border-zinc-200 dark:border-zinc-700' : 'border-zinc-100 dark:border-zinc-800' }} hover:bg-violet-50 dark:hover:bg-violet-500/10"
                            style="top: {{ ($m - $weekStart) * $px }}px; height: {{ 30 * $px }}px"
                            aria-label="New booking {{ $day->format('D j M') }} at {{ sprintf('%02d:%02d', intdiv($m, 60), $m % 60) }}"></button>
                    @endfor

                    @foreach ($layout[$key] ?? [] as ['booking' => $booking, 'lane' => $lane, 'lanes' => $lanes])
                        @php
                            $bs = $booking->localStart();
                            $color = $booking->staff->color;
                            $top = (($bs->hour * 60 + $bs->minute) - $weekStart) * $px + 1;
                            $h = max(20, $booking->starts_at->diffInMinutes($booking->ends_at) * $px - 2);
                        @endphp
                        @php
                            $movable = in_array($booking->status, [\App\Enums\BookingStatus::Confirmed, \App\Enums\BookingStatus::PendingPayment], true) && $booking->starts_at->isFuture();
                        @endphp
                        <button type="button" wire:key="wb-{{ $booking->id }}" x-on:click="open({{ $booking->id }})" x-on:pointerdown="start($event, $el)"
                            data-booking-id="{{ $booking->id }}" data-duration="{{ $booking->starts_at->diffInMinutes($booking->ends_at) }}" data-movable="{{ $movable ? 1 : 0 }}"
                            @class([
                                'absolute z-10 overflow-hidden rounded-md border-l-[3px] px-1.5 py-0.5 text-left text-[11px] leading-tight shadow-sm select-none hover:z-20 hover:ring-2 hover:ring-zinc-400',
                                'cursor-grab' => $movable,
                                'opacity-60' => in_array($booking->status, [\App\Enums\BookingStatus::Completed, \App\Enums\BookingStatus::NoShow]),
                                'border-dashed' => $booking->status === \App\Enums\BookingStatus::PendingPayment,
                            ])
                            style="top: {{ $top }}px; height: {{ $h }}px; left: calc({{ $lane / $lanes * 100 }}% + 2px); width: calc({{ 100 / $lanes }}% - 4px); border-color: {{ $color }}; background: color-mix(in srgb, {{ $color }} 18%, white)"
                            title="{{ $bs->format('H:i') }} {{ $booking->customer->name }} · {{ $booking->serviceSummary() }} with {{ $booking->staff->name }}">
                            <div class="truncate font-semibold text-zinc-900">{{ $bs->format('H:i') }} {{ $booking->customer->name }}</div>
                            @if ($h >= 34)
                                <div class="truncate text-zinc-700">{{ $booking->serviceSummary() }}</div>
                            @endif
                            @if ($h >= 48 && $showTeam)
                                <div class="truncate text-zinc-500">{{ $booking->staff->name }}</div>
                            @endif
                        </button>
                    @endforeach

                    @if ($isToday)
                        @php
                            $nowTop = (($now->hour * 60 + $now->minute) - $weekStart) * $px;
                        @endphp
                        @if ($nowTop >= 0 && $nowTop <= $height)
                            <div class="pointer-events-none absolute inset-x-0 z-30 border-t-2 border-red-500" style="top: {{ $nowTop }}px"></div>
                        @endif
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>

@if ($showTeam)
    <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-500">
        @foreach ($cal->columns as $member)
            <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full" style="background: {{ $member->color }}"></span>{{ $member->name }}</span>
        @endforeach
    </div>
@endif
