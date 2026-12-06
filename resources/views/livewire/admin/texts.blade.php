<?php

use App\Models\Shop;
use App\Models\SmsLog;
use App\Support\TextMessages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/** Text message reminders: how many go out, to which shops, and roughly what they cost. */
new #[Layout('components.layouts.admin'), Title('Texts')] class extends Component {
    use WithPagination;

    /** The month shown, as 2026-12. */
    #[Url(except: '')]
    public string $month = '';

    #[Url(except: null)]
    public ?int $shop = null;

    public function updated(): void
    {
        $this->resetPage();
    }

    public function clearShop(): void
    {
        $this->shop = null;
        $this->resetPage();
    }

    public function with(): array
    {
        $months = collect(range(0, 11))->mapWithKeys(fn ($i) => [now()->startOfMonth()->subMonths($i)->format('Y-m') => now()->startOfMonth()->subMonths($i)->format('F Y')]);
        $month = $months->has($this->month) ? $this->month : $months->keys()->first();
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $inMonth = fn () => SmsLog::query()->whereBetween('created_at', [$start, $end])->when($this->shop, fn ($q) => $q->where('shop_id', $this->shop));

        $sent = $inMonth()->counted()->count();
        $parts = (int) $inMonth()->counted()->sum('segments');
        $cost = TextMessages::partCost();

        // This month so far, scaled up to the whole month.
        $isCurrent = $start->isSameMonth(now());
        $elapsed = $isCurrent ? max(1, now()->day) : $start->daysInMonth;
        $projected = $isCurrent ? (int) round($sent / $elapsed * $start->daysInMonth) : $sent;

        $byShop = $inMonth()
            ->select('shop_id',
                DB::raw("sum(case when status in ('".implode("','", SmsLog::SENT)."') then 1 else 0 end) as sent"),
                DB::raw("sum(case when status in ('".implode("','", SmsLog::SENT)."') then segments else 0 end) as parts"),
                DB::raw("sum(case when status = 'delivered' then 1 else 0 end) as delivered"),
                DB::raw("sum(case when status = 'over_limit' then 1 else 0 end) as held_back"),
                DB::raw("sum(case when status in ('failed', 'undelivered', 'failed_after_send') then 1 else 0 end) as failed"))
            ->groupBy('shop_id')->orderByDesc('sent')->get();
        $shops = Shop::whereIn('id', $byShop->pluck('shop_id')->filter())->pluck('name', 'id');

        return [
            'months' => $months,
            'monthLabel' => $months[$month],
            'isCurrent' => $isCurrent,
            'sent' => $sent,
            'parts' => $parts,
            'cost' => $parts * $cost / 100,
            'projected' => $projected,
            'projectedCost' => $sent ? $projected * ($parts / $sent) * $cost / 100 : 0,
            'over' => $inMonth()->where('status', 'over_limit')->count(),
            'delivered' => $inMonth()->where('status', 'delivered')->count(),
            'shopsTexting' => $byShop->where('sent', '>', 0)->count(),
            'byShop' => $byShop,
            'shopNames' => $shops,
            'filteredShop' => $this->shop ? Shop::find($this->shop, ['id', 'name']) : null,
            'texts' => $inMonth()->with('shop:id,name')->latest('id')->paginate(30),
            'allowance' => TextMessages::allowance(),
            'mode' => TextMessages::mode(),
            'partCost' => $cost,
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Texts</flux:heading>
            <flux:subheading>Reminder texts sent through Twilio, and what they roughly cost at {{ rtrim(rtrim(number_format($partCost, 2), '0'), '.') }}p a part.</flux:subheading>
        </div>
        <div class="flex items-center gap-2">
            @if ($filteredShop)
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearShop">Only {{ $filteredShop->name }}</flux:button>
            @endif
            <flux:select wire:model.live="month" class="w-44">
                @foreach ($months as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    @if ($mode === 'off')
        <flux:callout icon="information-circle" variant="secondary">
            <flux:callout.text>Text reminders are off. Turn them on, for chosen shops or all of them, in <flux:link :href="route('admin.settings')" wire:navigate>Settings</flux:link>.</flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text class="text-sm">Texts sent</flux:text>
            <div class="mt-1 text-2xl font-semibold tabular-nums">{{ number_format($sent) }}</div>
            <flux:text class="text-xs">{{ number_format($parts) }} {{ Str::plural('part', $parts) }}{{ $sent ? ' · '.number_format($delivered).' confirmed delivered' : '' }}</flux:text>
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text class="text-sm">Rough cost</flux:text>
            <div class="mt-1 text-2xl font-semibold tabular-nums">£{{ number_format($cost, 2) }}</div>
            @if ($isCurrent && $sent)
                <flux:text class="text-xs">On course for about {{ number_format($projected) }} texts, £{{ number_format($projectedCost, 2) }}, this month</flux:text>
            @endif
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text class="text-sm">Average per shop</flux:text>
            <div class="mt-1 text-2xl font-semibold tabular-nums">{{ $shopsTexting ? number_format($sent / $shopsTexting, 1) : '0' }}</div>
            <flux:text class="text-xs">{{ $shopsTexting }} {{ Str::plural('shop', $shopsTexting) }} texting · allowance {{ $allowance }} each</flux:text>
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text class="text-sm">Held back by the allowance</flux:text>
            <div class="mt-1 text-2xl font-semibold tabular-nums">{{ number_format($over) }}</div>
            <flux:text class="text-xs">Reminders that went by email only, because the shop had used its texts</flux:text>
        </div>
    </div>

    @unless ($filteredShop)
        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                    <tr>
                        <th class="px-4 py-3">Shop</th>
                        <th class="px-4 py-3 text-right">Sent</th>
                        <th class="px-4 py-3 text-right">Of allowance</th>
                        <th class="px-4 py-3 text-right">Parts</th>
                        <th class="px-4 py-3 text-right">Rough cost</th>
                        <th class="px-4 py-3 text-right">Held back</th>
                        <th class="px-4 py-3 text-right">Not delivered</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @forelse ($byShop as $row)
                        <tr wire:key="shop-{{ $row->shop_id }}">
                            <td class="px-4 py-3">
                                @if ($row->shop_id && isset($shopNames[$row->shop_id]))
                                    <flux:link wire:click="$set('shop', {{ $row->shop_id }})" class="cursor-pointer">{{ $shopNames[$row->shop_id] }}</flux:link>
                                @else
                                    <span class="text-zinc-400">Deleted shop</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row->sent }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $allowance ? round($row->sent / $allowance * 100).'%' : '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row->parts }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">£{{ number_format($row->parts * $partCost / 100, 2) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row->held_back ?: '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row->failed ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-zinc-500">No texts in {{ $monthLabel }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endunless

    <div>
        <flux:heading>Texts in {{ $monthLabel }}</flux:heading>
        <flux:text class="text-sm">Numbers and messages are cleared after {{ \App\Models\SmsLog::KEEP_DETAILS_DAYS }} days; the counts are kept.</flux:text>
    </div>
    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                <tr>
                    <th class="px-4 py-3">When</th>
                    <th class="px-4 py-3">To</th>
                    <th class="px-4 py-3">Message</th>
                    <th class="px-4 py-3">Shop</th>
                    <th class="px-4 py-3">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($texts as $text)
                    <tr wire:key="text-{{ $text->id }}">
                        <td class="whitespace-nowrap px-4 py-3 text-zinc-500">{{ $text->created_at->format('j M, H:i') }}</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $text->to ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <span class="block max-w-md">{{ $text->body ?? '—' }}</span>
                            <span class="block text-xs text-zinc-500">{{ $text->segments }} {{ Str::plural('part', $text->segments) }}</span>
                            @if ($text->error)
                                <span class="mt-1 block max-w-md text-xs text-red-600 dark:text-red-400">{{ $text->error }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if ($text->shop)
                                <flux:link :href="route('admin.shops.show', $text->shop_id)" wire:navigate>{{ $text->shop->name }}</flux:link>
                            @else
                                <span class="text-zinc-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <flux:badge size="sm" :color="match ($text->status) { 'delivered' => 'green', 'sent' => 'zinc', 'over_limit' => 'amber', default => 'red' }">{{ $text->statusLabel() }}</flux:badge>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-zinc-500">No texts in {{ $monthLabel }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $texts->links() }}
</div>
