<?php

use App\Models\Staff;
use App\Models\WorkingHour;
use App\Support\CurrentShop;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Component;

/**
 * Weekly hours editor. With no staffId it edits the shop's opening hours;
 * with a staffId it edits that person's own rota (or lets them follow the shop's hours).
 */
new class extends Component {
    public ?int $staffId = null;

    public bool $useShopHours = false;

    /** @var array<int, array{open: bool, ranges: array<int, array{start: string, end: string}>}> */
    public array $days = [];

    public function mount(?int $staffId = null): void
    {
        $shop = CurrentShop::getOrFail();
        abort_unless(CurrentShop::canManage(), 403);

        if ($staffId) {
            abort_unless(Staff::where('shop_id', $shop->id)->whereKey($staffId)->exists(), 404);
        }

        $this->staffId = $staffId;

        $rows = WorkingHour::where('shop_id', $shop->id)->where('staff_id', $staffId)->orderBy('starts_at')->get();

        if ($staffId && $rows->isEmpty()) {
            $this->useShopHours = true;
            $rows = WorkingHour::where('shop_id', $shop->id)->whereNull('staff_id')->orderBy('starts_at')->get();
        }

        foreach (WorkingHour::DAYS as $dow => $label) {
            $ranges = $rows->where('day_of_week', $dow)->map(fn ($r) => ['start' => substr($r->starts_at, 0, 5), 'end' => substr($r->ends_at, 0, 5)])->values()->all();
            $this->days[$dow] = ['open' => $ranges !== [], 'ranges' => $ranges ?: [['start' => '09:00', 'end' => '17:30']]];
        }
    }

    public function addRange(int $dow): void
    {
        $last = end($this->days[$dow]['ranges']);
        $this->days[$dow]['ranges'][] = ['start' => $last['end'] ?? '13:00', 'end' => '18:00'];
    }

    public function removeRange(int $dow, int $i): void
    {
        unset($this->days[$dow]['ranges'][$i]);
        $this->days[$dow]['ranges'] = array_values($this->days[$dow]['ranges']);

        if ($this->days[$dow]['ranges'] === []) {
            $this->days[$dow] = ['open' => false, 'ranges' => [['start' => '09:00', 'end' => '17:30']]];
        }
    }

    public function copyToAll(int $from): void
    {
        foreach (array_keys($this->days) as $dow) {
            if ($dow !== $from && $this->days[$dow]['open']) {
                $this->days[$dow]['ranges'] = $this->days[$from]['ranges'];
            }
        }
    }

    public function save(): void
    {
        $shop = CurrentShop::getOrFail();
        abort_unless(CurrentShop::canManage(), 403);

        $rows = [];

        if (! ($this->staffId && $this->useShopHours)) {
            foreach ($this->days as $dow => $day) {
                if (! $day['open']) {
                    continue;
                }

                $ranges = collect($day['ranges'])->sortBy('start')->values();
                foreach ($ranges as $i => $range) {
                    $valid = preg_match('/^\d{2}:\d{2}$/', $range['start']) && preg_match('/^\d{2}:\d{2}$/', $range['end']);
                    if (! $valid || $range['start'] >= $range['end']) {
                        $this->addError("days.$dow", WorkingHour::DAYS[$dow].': each period must finish after it starts.');

                        return;
                    }
                    if ($i > 0 && $range['start'] < $ranges[$i - 1]['end']) {
                        $this->addError("days.$dow", WorkingHour::DAYS[$dow].': periods overlap.');

                        return;
                    }

                    $rows[] = ['shop_id' => $shop->id, 'staff_id' => $this->staffId, 'day_of_week' => $dow, 'starts_at' => $range['start'], 'ends_at' => $range['end'], 'created_at' => now(), 'updated_at' => now()];
                }
            }
        }

        DB::transaction(function () use ($shop, $rows) {
            WorkingHour::where('shop_id', $shop->id)->where('staff_id', $this->staffId)->delete();
            WorkingHour::insert($rows);
        });

        $this->resetErrorBag();
        Flux::toast(variant: 'success', text: 'Hours saved.');
    }
}; ?>

<form wire:submit="save" class="space-y-4">
    @if ($staffId)
        <flux:switch wire:model.live="useShopHours" label="Same as shop opening hours" />
    @endif

    @unless ($staffId && $useShopHours)
        {{-- Sized by its own width (it sits in a narrow side column on a team member's page). --}}
        <div class="@container divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @foreach (\App\Models\WorkingHour::DAYS as $dow => $label)
                <div class="flex flex-col gap-3 p-4 @lg:flex-row @lg:items-start" wire:key="day-{{ $dow }}">
                    <div class="shrink-0 @lg:w-36 @lg:pt-1.5">
                        <flux:switch wire:model.live="days.{{ $dow }}.open" :label="$label" align="left" />
                    </div>
                    <div class="min-w-0 flex-1 space-y-2">
                        @if ($days[$dow]['open'])
                            @foreach ($days[$dow]['ranges'] as $i => $range)
                                <div class="flex items-center gap-2" wire:key="r-{{ $dow }}-{{ $i }}">
                                    <flux:input type="time" step="300" size="sm" wire:model="days.{{ $dow }}.ranges.{{ $i }}.start" class="min-w-0 flex-1 @lg:max-w-32" />
                                    <span class="shrink-0 text-sm text-zinc-500">to</span>
                                    <flux:input type="time" step="300" size="sm" wire:model="days.{{ $dow }}.ranges.{{ $i }}.end" class="min-w-0 flex-1 @lg:max-w-32" />
                                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeRange({{ $dow }}, {{ $i }})" aria-label="Remove period" />
                                </div>
                            @endforeach
                            <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                                <button type="button" class="whitespace-nowrap text-violet-600 hover:underline dark:text-violet-400" wire:click="addRange({{ $dow }})">+ Add a break</button>
                                <button type="button" class="whitespace-nowrap text-zinc-500 hover:underline" wire:click="copyToAll({{ $dow }})">Copy to all open days</button>
                            </div>
                        @else
                            <div class="text-sm text-zinc-500 @lg:pt-1.5">Closed</div>
                        @endif
                        <flux:error name="days.{{ $dow }}" />
                    </div>
                </div>
            @endforeach
        </div>
    @endunless

    <flux:button type="submit" variant="primary">Save hours</flux:button>
</form>
