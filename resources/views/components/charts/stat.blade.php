{{--
    A stat tile: label, value, and an optional change vs the previous period.
    $change is a whole percentage (or null for "nothing to compare"); $upIsGood flips the colour logic.
    $icon and $tone add a small tinted icon by the label: violet for money and bookings, orange for the website, zinc for neutral.
--}}
@props(['label', 'value', 'change' => null, 'hint' => null, 'upIsGood' => true, 'hero' => false, 'icon' => null, 'tone' => 'zinc'])

@php
    $chip = [
        'violet' => 'bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300',
        'orange' => 'bg-orange-100 text-orange-700 dark:bg-orange-500/15 dark:text-orange-300',
        'zinc' => 'bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-300',
    ][$tone] ?? '';
@endphp

@php
    $good = $change !== null && $change !== 0 && (($change > 0) === $upIsGood);
@endphp

<div {{ $attributes->class(['rounded-xl border p-5', 'border-zinc-200 dark:border-zinc-700' => ! $hero,
    'border-violet-200 bg-linear-to-br from-violet-50 to-white dark:border-violet-500/30 dark:from-violet-500/10 dark:to-transparent' => $hero]) }}>
    <div class="flex items-center gap-2 text-sm text-zinc-500 dark:text-zinc-400">
        @if ($icon)
            <span class="flex size-7 shrink-0 items-center justify-center rounded-lg {{ $chip }}"><flux:icon :icon="$icon" variant="micro" /></span>
        @endif
        {{ $label }}
    </div>
    <div @class(['mt-1 font-semibold tracking-tight text-zinc-900 dark:text-white', 'text-5xl' => $hero, 'text-2xl' => ! $hero])>{{ $value }}</div>
    <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
        @if ($change !== null)
            <span @class([
                'inline-flex items-center gap-0.5 font-medium',
                'text-[#006c10] dark:text-[#53c556]' => $good,
                'text-red-700 dark:text-red-400' => ! $good && $change !== 0,
                'text-zinc-500' => $change === 0,
            ])>
                @if ($change > 0) <flux:icon.arrow-up-right variant="micro" /> @elseif ($change < 0) <flux:icon.arrow-down-right variant="micro" /> @endif
                {{ $change > 0 ? '+' : '' }}{{ $change }}%
            </span>
        @endif
        @if ($hint)
            <span class="text-zinc-500 dark:text-zinc-400">{{ $hint }}</span>
        @endif
    </div>
</div>
