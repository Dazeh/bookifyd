{{--
    Ranked horizontal bars, one series. Rows: [name, value, display, detail?], largest first.
    The value sits at the tip of each bar; the share is in the tooltip and the table.
    $color is the bar colour (a CSS value); $colors gives some rows their own, by name (e.g. each team member's calendar colour).
--}}
@props(['rows' => [], 'title' => 'Chart', 'empty' => 'Nothing to show yet.', 'color' => 'var(--viz-series)', 'colors' => []])

@php($max = max(1, collect($rows)->max('value') ?? 0))

<figure {{ $attributes->class('min-w-0') }}>
    @if (empty($rows))
        <p class="py-8 text-center text-sm text-zinc-500">{{ $empty }}</p>
    @else
        <ul class="space-y-2" aria-label="{{ $title }}">
            @foreach ($rows as $row)
                <li tabindex="0" class="group relative grid grid-cols-[minmax(0,6.5rem)_minmax(0,1fr)] sm:grid-cols-[minmax(0,8.5rem)_minmax(0,1fr)] items-center gap-3 rounded-md px-1 py-0.5 text-sm outline-none hover:bg-zinc-50 focus-visible:bg-zinc-50 dark:hover:bg-white/5 dark:focus-visible:bg-white/5"
                    aria-label="{{ $row['name'] }}: {{ $row['display'] }}{{ ! empty($row['detail']) ? ', '.$row['detail'] : '' }}">
                    <span class="truncate text-zinc-600 dark:text-zinc-300" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                    <span class="flex min-w-0 items-center gap-2">
                        <span class="h-4 shrink-0 rounded-r-[4px]" style="background: {{ $colors[$row['name']] ?? $color }}; width: max(3px, calc((100% - 5.5rem) * {{ round($row['value'] / $max, 4) }}))"></span>
                        <span class="whitespace-nowrap font-medium tabular-nums">{{ $row['display'] }}</span>
                    </span>
                    @if (! empty($row['detail']))
                        <span class="pointer-events-none absolute -top-7 right-1 z-20 hidden whitespace-nowrap rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs text-zinc-500 shadow-sm group-hover:block group-focus-visible:block dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-400">{{ $row['detail'] }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
        <x-charts.table :rows="$rows" />
    @endif
</figure>
