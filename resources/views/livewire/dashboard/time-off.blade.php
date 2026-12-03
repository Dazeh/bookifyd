<?php

use App\Models\Staff;
use App\Models\TimeOff;
use App\Support\CurrentShop;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Livewire\Volt\Component;

/** Holidays and closures. With no staffId, entries close the whole shop. */
new class extends Component {
    public ?int $staffId = null;

    public string $startDate = '';
    public string $endDate = '';
    public bool $allDay = true;
    public string $startTime = '09:00';
    public string $endTime = '17:00';
    public string $reason = '';

    public function mount(?int $staffId = null): void
    {
        abort_unless(CurrentShop::canManage(), 403);

        if ($staffId) {
            abort_unless(Staff::where('shop_id', CurrentShop::getOrFail()->id)->whereKey($staffId)->exists(), 404);
        }

        $this->staffId = $staffId;
        $this->startDate = $this->endDate = now(CurrentShop::getOrFail()->timezone)->format('Y-m-d');
    }

    public function add(): void
    {
        $shop = CurrentShop::getOrFail();
        abort_unless(CurrentShop::canManage(), 403);

        $this->validate([
            'startDate' => ['required', 'date'],
            'endDate' => ['required', 'date', 'after_or_equal:startDate'],
            'startTime' => ['required_if:allDay,false', 'date_format:H:i'],
            'endTime' => ['required_if:allDay,false', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:120'],
        ]);

        $tz = $shop->timezone;
        $start = $this->allDay
            ? CarbonImmutable::parse($this->startDate, $tz)->startOfDay()
            : CarbonImmutable::parse($this->startDate.' '.$this->startTime, $tz);
        $end = $this->allDay
            ? CarbonImmutable::parse($this->endDate, $tz)->addDay()->startOfDay()
            : CarbonImmutable::parse($this->endDate.' '.$this->endTime, $tz);

        if ($end->lte($start)) {
            $this->addError('endTime', 'The end must be after the start.');

            return;
        }

        TimeOff::create([
            'shop_id' => $shop->id,
            'staff_id' => $this->staffId,
            'starts_at' => $start->utc(),
            'ends_at' => $end->utc(),
            'reason' => $this->reason ?: null,
        ]);

        $this->reset('reason');
        Flux::toast(variant: 'success', text: 'Time off added. Existing bookings in this period are not cancelled automatically.');
    }

    public function remove(int $id): void
    {
        TimeOff::where('shop_id', CurrentShop::getOrFail()->id)->where('staff_id', $this->staffId)->whereKey($id)->delete();
    }

    public function with(): array
    {
        $shop = CurrentShop::getOrFail();

        return [
            'tz' => $shop->timezone,
            'entries' => TimeOff::where('shop_id', $shop->id)
                ->where('staff_id', $this->staffId)
                ->where('ends_at', '>', now())
                ->orderBy('starts_at')
                ->get(),
        ];
    }
}; ?>

<div class="space-y-4">
    <form wire:submit="add" class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <div class="grid gap-3 sm:grid-cols-2">
            <flux:input type="date" wire:model="startDate" label="From" />
            <flux:input type="date" wire:model="endDate" label="Until" />
        </div>
        <flux:checkbox wire:model.live="allDay" label="All day" />
        @unless ($allDay)
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:input type="time" step="300" wire:model="startTime" label="Start time" />
                <flux:input type="time" step="300" wire:model="endTime" label="End time" />
            </div>
        @endunless
        <flux:input wire:model="reason" label="Reason (shown in the calendar)" placeholder="{{ $staffId ? 'Holiday, training…' : 'Bank holiday, refurbishment…' }}" />
        <flux:button type="submit" size="sm">Add</flux:button>
    </form>

    <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
        @forelse ($entries as $entry)
            @php
                $s = $entry->starts_at->setTimezone($tz);
                $e = $entry->ends_at->setTimezone($tz);
                $allDay = $s->format('H:i') === '00:00' && $e->format('H:i') === '00:00';
            @endphp
            <div class="flex items-center justify-between gap-4 p-3 text-sm" wire:key="off-{{ $entry->id }}">
                <div>
                    <div class="font-medium">
                        @if ($allDay)
                            {{ $s->format('D j M Y') }}{{ $s->diffInDays($e) > 1 ? ' – '.$e->subDay()->format('D j M Y') : '' }}
                        @else
                            {{ $s->format('D j M Y H:i') }} – {{ $s->isSameDay($e) ? $e->format('H:i') : $e->format('D j M Y H:i') }}
                        @endif
                    </div>
                    @if ($entry->reason) <div class="text-zinc-500">{{ $entry->reason }}</div> @endif
                </div>
                <flux:button size="xs" variant="ghost" icon="trash" wire:click="remove({{ $entry->id }})" aria-label="Remove" />
            </div>
        @empty
            <div class="p-4 text-sm text-zinc-500">Nothing scheduled.</div>
        @endforelse
    </div>
</div>
