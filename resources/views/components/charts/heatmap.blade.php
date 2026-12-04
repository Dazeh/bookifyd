{{--
    Busy times: bookings by weekday and hour, one hue light → dark (4 steps plus "none").
    $data = ['hours' => [9, 10, …], 'rows' => ['Mon' => [counts…], …], 'max' => n]
--}}
@props(['data', 'title' => 'Busiest times'])

@php
    $hours = $data['hours'];
    $max = max(1, $data['max']);
    $level = fn ($n) => $n === 0 ? 0 : min(4, (int) ceil($n / $max * 4));
    $hourLabel = fn ($h) => $h === 0 ? '12am' : ($h < 12 ? $h.'am' : ($h === 12 ? '12pm' : ($h - 12).'pm'));
    $every = count($hours) > 10 ? 2 : 1;
@endphp

<figure {{ $attributes->class('min-w-0') }}>
    @if (empty($hours))
        <p class="py-8 text-center text-sm text-zinc-500">No appointments in this period.</p>
    @else
        <div class="overflow-x-auto pb-1">
            <div class="grid min-w-[22rem] gap-[2px]" style="grid-template-columns: 2.5rem repeat({{ count($hours) }}, minmax(0, 1fr))" role="img" aria-label="{{ $title }}">
                <span></span>
                @foreach ($hours as $i => $h)
                    <span class="pb-1 text-center text-[11px] text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $i % $every === 0 ? $hourLabel($h) : '' }}</span>
                @endforeach

                @foreach ($data['rows'] as $day => $counts)
                    <span class="self-center text-xs text-zinc-500 dark:text-zinc-400">{{ $day }}</span>
                    @foreach ($counts as $i => $n)
                        <span tabindex="0" class="group relative h-7 rounded-[3px] outline-none transition hover:ring-2 hover:ring-zinc-900/30 focus-visible:ring-2 focus-visible:ring-zinc-900/40 dark:hover:ring-white/40"
                            style="background: var(--viz-heat-{{ $level($n) }})"
                            aria-label="{{ $day }} {{ $hourLabel($hours[$i]) }}: {{ $n }} {{ Str::plural('booking', $n) }}">
                            <span @class([
                                    'pointer-events-none absolute bottom-full z-20 mb-1.5 hidden whitespace-nowrap rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs shadow-sm group-hover:block group-focus-visible:block dark:border-zinc-700 dark:bg-zinc-900',
                                    'left-0' => $i < count($hours) / 2,
                                    'right-0' => $i >= count($hours) / 2,
                                ])>
                                <span class="block text-sm font-semibold text-zinc-900 dark:text-white">{{ $n }} {{ Str::plural('booking', $n) }}</span>
                                <span class="block text-zinc-500 dark:text-zinc-400">{{ $day }}, {{ $hourLabel($hours[$i]) }}–{{ $hourLabel(($hours[$i] + 1) % 24) }}</span>
                            </span>
                        </span>
                    @endforeach
                @endforeach
            </div>
        </div>

        {{-- scale --}}
        <div class="mt-3 flex items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400" aria-hidden="true">
            <span>Quiet</span>
            @foreach (range(0, 4) as $l)
                <span class="size-3.5 rounded-[3px]" style="background: var(--viz-heat-{{ $l }})"></span>
            @endforeach
            <span>Busy</span>
            <span class="ml-2">(busiest hour: {{ $data['max'] }} {{ Str::plural('booking', $data['max']) }})</span>
        </div>

        <x-charts.table :rows="collect($data['rows'])->flatMap(fn ($counts, $day) => collect($counts)->map(fn ($n, $i) => ['name' => $day.' '.$hourLabel($hours[$i]), 'display' => $n, 'detail' => '']))->filter(fn ($r) => $r['display'] > 0)->values()->all()" />
    @endif
</figure>
