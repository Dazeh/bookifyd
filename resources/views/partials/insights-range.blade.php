{{-- Period filter and CSV export for the Insights pages (see App\Livewire\Concerns\PicksInsightsRange).
     Needs $range, $from, $to, $picking, and $exports: [action argument => menu label]. --}}
@php
    $custom = $range === 'custom' && $from && $to;
    $customLabel = $custom
        ? \Carbon\Carbon::parse($from)->format(\Carbon\Carbon::parse($from)->year === \Carbon\Carbon::parse($to)->year ? 'j M' : 'j M Y').' – '.\Carbon\Carbon::parse($to)->format('j M Y')
        : 'Custom';
    $button = 'inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition';
    $on = 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900';
    $off = 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-white/10';
@endphp

<div class="flex flex-col items-stretch gap-3 sm:items-end">
    <div class="flex flex-wrap items-center gap-2 sm:justify-end">
        <div class="inline-flex flex-wrap rounded-lg border border-zinc-200 p-0.5 dark:border-zinc-700" role="group" aria-label="Period">
            @foreach (\App\Services\InsightsService::RANGES as $key => $label)
                <button type="button" wire:click="choosePreset('{{ $key }}')" aria-pressed="{{ $range === $key ? 'true' : 'false' }}"
                    @class([$button, $range === $key ? $on : $off])>{{ $label }}</button>
            @endforeach
            <button type="button" wire:click="{{ $picking ? 'cancelPicking' : 'startPicking' }}" aria-pressed="{{ $custom ? 'true' : 'false' }}" aria-expanded="{{ $picking ? 'true' : 'false' }}"
                @class([$button, $custom ? $on : $off])>
                <flux:icon.calendar-days variant="micro" /> {{ $customLabel }}
            </button>
    </div>

        <flux:dropdown position="bottom" align="end">
            <flux:button size="sm" icon="arrow-down-tray" icon:trailing="chevron-down">Export CSV</flux:button>
            <flux:menu>
                @foreach ($exports as $what => $label)
                    <flux:menu.item wire:click="export('{{ $what }}')">{{ $label }}</flux:menu.item>
                @endforeach
            </flux:menu>
        </flux:dropdown>
    </div>

    @if ($picking)
        <form wire:submit="applyDates" class="flex flex-wrap items-end gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
            <flux:input type="date" wire:model="from" label="From" size="sm" :max="now()->toDateString()" class="w-40" />
            <flux:input type="date" wire:model="to" label="To" size="sm" class="w-40" />
            <div class="flex gap-2">
                <flux:button type="button" size="sm" variant="ghost" wire:click="cancelPicking">Cancel</flux:button>
                <flux:button type="submit" size="sm" variant="primary">Apply</flux:button>
            </div>
        </form>
    @endif
</div>
