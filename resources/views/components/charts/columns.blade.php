{{--
    Columns over time, one series. Points: [label, short, value, display, detail?].
    $format turns an axis value into text (e.g. compact money). Hover or focus a column for its tooltip;
    "View as table" gives every value without hovering.
--}}
@props(['points' => [], 'format' => null, 'title' => 'Chart', 'minStep' => 1, 'color' => 'var(--viz-series)'])

@php
    $format ??= fn ($v) => number_format($v);
    $count = count($points);
    $max = max(1, collect($points)->max('value') ?? 0);

    // Four or so round steps (1, 2, 2.5, 5 × 10ⁿ) that clear the tallest column.
    $raw = $max / 4;
    $magnitude = 10 ** floor(log10($raw ?: 1));
    $step = collect([1, 2, 2.5, 5, 10])->map(fn ($m) => $m * $magnitude)->first(fn ($s) => $s >= $raw) ?: $magnitude;
    $step = max($minStep, $step);   // money is in pence: no 50p gridlines
    $top = ceil($max / $step) * $step;
    $ticks = range(0, $top, $step);

    $every = max(1, (int) ceil($count / 8));   // x labels: about eight, evenly spaced
@endphp

<figure {{ $attributes->class('min-w-0') }}>
    <div class="flex gap-2" role="img" aria-label="{{ $title }}">
        {{-- y axis --}}
        <div class="relative h-52 w-11 shrink-0 text-right text-xs tabular-nums text-zinc-500 dark:text-zinc-400" aria-hidden="true">
            @foreach ($ticks as $tick)
                <span class="absolute right-0 translate-y-1/2 leading-none" style="bottom: {{ $tick / $top * 100 }}%">{{ $format($tick) }}</span>
            @endforeach
        </div>

        <div class="relative h-52 flex-1">
            {{-- grid --}}
            @foreach ($ticks as $tick)
                <div @class(['absolute inset-x-0 border-t', 'border-(--viz-axis)' => $tick == 0, 'border-(--viz-grid)' => $tick != 0]) style="bottom: {{ $tick / $top * 100 }}%" aria-hidden="true"></div>
            @endforeach

            {{-- columns: the whole slot is the hover target --}}
            <div class="absolute inset-0 flex items-end">
                @foreach ($points as $i => $point)
                    @php($pct = $point['value'] / $top * 100)
                    <div tabindex="0" class="group relative flex h-full min-w-0 flex-1 items-end justify-center px-px outline-none"
                        aria-label="{{ $point['label'] }}: {{ $point['display'] }}{{ ! empty($point['detail']) ? ', '.$point['detail'] : '' }}">
                        <div class="w-full max-w-6 rounded-t-[4px] transition-opacity group-hover:opacity-70 group-focus-visible:opacity-70" style="background: {{ $color }}; height: {{ $pct }}%"></div>
                        <div @class([
                                'pointer-events-none absolute z-20 mb-1.5 hidden whitespace-nowrap rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs shadow-sm group-hover:block group-focus-visible:block dark:border-zinc-700 dark:bg-zinc-900',
                                'left-0' => $i < $count / 3,
                                'right-0' => $i > $count * 2 / 3,
                                'left-1/2 -translate-x-1/2' => $i >= $count / 3 && $i <= $count * 2 / 3,
                            ]) style="bottom: {{ $pct }}%">
                            <div class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $point['display'] }}</div>
                            <div class="text-zinc-500 dark:text-zinc-400">{{ $point['label'] }}@if (! empty($point['detail'])) · {{ $point['detail'] }}@endif</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- x axis --}}
    <div class="ml-13 mt-2 flex text-xs text-zinc-500 dark:text-zinc-400" aria-hidden="true">
        @foreach ($points as $i => $point)
            <div @class(['min-w-0 flex-1 overflow-visible whitespace-nowrap text-center', 'max-sm:invisible' => $i % ($every * 2) !== 0])>{{ $i % $every === 0 ? $point['short'] : '' }}</div>
        @endforeach
    </div>

    <x-charts.table :rows="$points" name="label" />
</figure>
