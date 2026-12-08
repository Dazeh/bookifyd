<?php

use App\Models\PlatformStat;
use App\Models\Shop;
use App\Models\SubscriptionPayment;
use App\Services\BillingService;
use App\Support\Money;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Growth')] class extends Component {
    /** Funnel period in days (0 = all time). */
    #[Url(except: 90)]
    public int $days = 90;

    /** Stripe's cancellation feedback codes, as people would say them. */
    public const REASONS = [
        'too_expensive' => 'Too expensive', 'missing_features' => 'Missing features', 'switched_service' => 'Switched to another service',
        'unused' => "Wasn't using it", 'customer_service' => 'Customer service', 'too_complex' => 'Too complicated',
        'low_quality' => 'Quality', 'other' => 'Other',
    ];

    public function with(BillingService $billing): array
    {
        $prices = $billing->enabled() ? rescue(fn () => $billing->prices(), report: true) : null;
        $currency = $prices['currency'] ?? 'gbp';
        $money = fn (?int $minor) => $minor === null ? '—' : Money::format($minor, $currency);

        $mrr = $prices ? $billing->monthlyRecurringRevenue() : null;
        $active = Shop::real()->inBillingState('active')->count();
        $monthAgo = PlatformStat::where('date', '<=', today()->subDays(30))->orderByDesc('date')->first();

        // Trials that have finished, and how many went on to pay.
        $trialsDone = Shop::real()->whereNotNull('trial_ends_at')->where('trial_ends_at', '<', now());
        $finished = (clone $trialsDone)->count();
        $converted = (clone $trialsDone)->where(fn ($q) => $q
            ->whereIn('id', SubscriptionPayment::select('shop_id'))
            ->orWhereIn('subscription_status', ['active', 'past_due']))->count();

        $cancelled30 = Shop::real()->where('subscription_status', 'canceled')->where('canceled_at', '>=', now()->subDays(30))->count();

        // MRR at the end of each month we have a snapshot for (last 12).
        $history = PlatformStat::where('date', '>=', today()->subMonths(11)->startOfMonth())->whereNotNull('mrr')->orderBy('date')->get()
            ->groupBy(fn ($s) => $s->date->format('Y-m'))->map->last()->values();

        return [
            'billingOn' => (bool) $prices,
            'reasonLabels' => self::REASONS,
            'money' => $money,
            'cards' => [
                ['Monthly recurring revenue', $money($mrr), $monthAgo?->mrr !== null && $mrr !== null ? $this->change($mrr, $monthAgo->mrr).' vs 30 days ago' : 'Change shows once there are 30 days of history'],
                ['Paying shops', number_format($active), $monthAgo ? $this->change($active, $monthAgo->active).' vs 30 days ago' : Shop::real()->inBillingState('trialing')->count().' on a trial'],
                ['Average per paying shop', $active && $mrr !== null ? $money(intdiv($mrr, $active)) : '—', 'a month'],
                ['Trials that convert', $finished ? round($converted / $finished * 100).'%' : '—', "$converted of $finished finished trials"],
                ['Cancelled', number_format($cancelled30), 'in the last 30 days'.($monthAgo?->active ? ' ('.round($cancelled30 / $monthAgo->active * 100, 1).'% of paying)' : '')],
            ],
            'history' => $history,
            'historyMax' => max(1, (int) $history->max('mrr')),
            'funnel' => $this->funnel(),
            'endingSoon' => Shop::real()->with('owner')->inBillingState('trialing')->whereBetween('trial_ends_at', [now(), now()->addDays(7)])->orderBy('trial_ends_at')->get(),
            'lapsed' => Shop::real()->with('owner')->whereNotNull('trial_ends_at')->whereBetween('trial_ends_at', [now()->subDays(60), now()])
                ->where('billing_exempt', false)
                ->where(fn ($q) => $q->whereNull('subscription_status')->orWhereIn('subscription_status', ['canceled', 'incomplete', 'incomplete_expired', 'paused']))
                ->whereNotIn('id', SubscriptionPayment::whereNotNull('shop_id')->select('shop_id'))
                ->orderByDesc('trial_ends_at')->take(20)->get(),
            'cancellations' => Shop::real()->with('owner')->whereNotNull('canceled_at')->orderByDesc('canceled_at')->take(20)->get(),
            'reasons' => Shop::real()->whereNotNull('canceled_at')->whereNotNull('cancel_reason')->selectRaw('cancel_reason, count(*) as total')
                ->groupBy('cancel_reason')->orderByDesc('total')->pluck('total', 'cancel_reason'),
            'pastDue' => Shop::real()->with('owner')->inBillingState('grace')->orderBy('payment_failed_at')->get(),
        ];
    }

    private function change(int $now, int $before): string
    {
        if ($before === 0) {
            return $now ? 'up from 0' : 'no change';
        }
        $pct = round(($now - $before) / $before * 100, 1);

        return ($pct > 0 ? '+' : '').$pct.'%';
    }

    /** From signing up to paying: shops that signed up in the period, and how far each got. */
    private function funnel(): array
    {
        $shops = fn () => Shop::real()->when($this->days, fn ($q) => $q->where('created_at', '>=', now()->subDays($this->days)));

        $steps = [
            'Created a shop' => $shops()->count(),
            'Added services' => $shops()->whereHas('services')->count(),
            'Added a bookable team member' => $shops()->whereHas('staff', fn ($q) => $q->where('is_active', true)->where('is_bookable', true))->count(),
            'Published their website' => $shops()->where('is_published', true)->count(),
            'Got a booking' => $shops()->whereHas('bookings')->count(),
            'Started a subscription' => $shops()->whereNotNull('subscription_id')->count(),
            'Paid' => $shops()->whereIn('id', SubscriptionPayment::whereNotNull('shop_id')->select('shop_id'))->count(),
        ];

        $top = max(1, reset($steps));

        return collect($steps)->map(fn ($n) => ['count' => $n, 'pct' => round($n / $top * 100)])->all();
    }
}; ?>

<div class="space-y-10">
    <div>
        <flux:heading size="xl">Growth</flux:heading>
        <flux:subheading>Revenue, trials, cancellations and where new shops get stuck.</flux:subheading>
    </div>

    @unless ($billingOn)
        <flux:callout icon="information-circle" variant="secondary" heading="Billing is off">
            <flux:callout.text>Revenue and trial numbers appear once Stripe billing is set up (Plans &amp; pricing). The funnel works either way.</flux:callout.text>
        </flux:callout>
    @endunless

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        @foreach ($cards as [$label, $value, $hint])
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:text class="text-sm">{{ $label }}</flux:text>
                <div class="mt-1 text-2xl font-semibold tabular-nums">{{ $value }}</div>
                <flux:text class="mt-1 text-xs">{{ $hint }}</flux:text>
            </div>
        @endforeach
    </div>

    <div class="grid gap-8 lg:grid-cols-2">
        {{-- MRR history --}}
        <section>
            <flux:heading size="lg">Monthly recurring revenue</flux:heading>
            <flux:text class="text-sm">At the end of each month. Recorded every night, so the history starts from when this was installed.</flux:text>
            <div class="mt-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                @if ($history->isEmpty())
                    <div class="py-10 text-center text-sm text-zinc-500">No history yet. The first point is recorded tonight.</div>
                @else
                    <div class="flex h-48 items-end gap-2" role="img" aria-label="Monthly recurring revenue by month">
                        @foreach ($history as $point)
                            <div class="group relative flex h-full flex-1 flex-col justify-end" title="{{ $point->date->format('F Y') }}: {{ $money($point->mrr) }}">
                                <div class="rounded-t bg-[#7c5a8a] transition group-hover:bg-[#553f5e] dark:bg-[#b48fc4]" style="height: {{ max(2, $point->mrr / $historyMax * 100) }}%"></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-2 flex gap-2 text-center text-[11px] text-zinc-500">
                        @foreach ($history as $point)
                            <div class="flex-1 truncate">{{ $point->date->format('M') }}</div>
                        @endforeach
                    </div>
                    <table class="sr-only">
                        <tr><th>Month</th><th>MRR</th></tr>
                        @foreach ($history as $point)
                            <tr><td>{{ $point->date->format('F Y') }}</td><td>{{ $money($point->mrr) }}</td></tr>
                        @endforeach
                    </table>
                @endif
            </div>
        </section>

        {{-- Funnel --}}
        <section>
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <flux:heading size="lg">Sign-up funnel</flux:heading>
                    <flux:text class="text-sm">Shops that signed up in the period, and how far they've got.</flux:text>
                </div>
                <flux:select wire:model.live="days" class="w-40" size="sm">
                    <flux:select.option value="30">Last 30 days</flux:select.option>
                    <flux:select.option value="90">Last 90 days</flux:select.option>
                    <flux:select.option value="365">Last year</flux:select.option>
                    <flux:select.option value="0">All time</flux:select.option>
                </flux:select>
            </div>
            <div class="mt-4 space-y-3 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                @foreach ($funnel as $step => $row)
                    <div>
                        <div class="flex justify-between text-sm">
                            <span>{{ $step }}</span>
                            <span class="tabular-nums text-zinc-500"><span class="font-medium text-zinc-900 dark:text-white">{{ number_format($row['count']) }}</span> · {{ $row['pct'] }}%</span>
                        </div>
                        <div class="mt-1 h-2 rounded-full bg-zinc-100 dark:bg-zinc-700">
                            <div class="h-2 rounded-full bg-[#7c5a8a] dark:bg-[#b48fc4]" style="width: {{ $row['pct'] }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <div class="grid gap-8 lg:grid-cols-2">
        @foreach ([
            ['Trials ending in the next 7 days', 'A good moment to check in.', $endingSoon, fn ($s) => 'Ends '.$s->trial_ends_at->format('D j M')],
            ['Payment failed', "They'll be paused when the grace period ends.", $pastDue, fn ($s) => 'Paused on '.$s->graceEndsAt()?->format('j M')],
            ['Trial ended without paying', 'In the last 60 days.', $lapsed, fn ($s) => 'Ended '.$s->trial_ends_at->format('j M')],
        ] as [$title, $hint, $list, $when])
            <section>
                <flux:heading size="lg">{{ $title }}</flux:heading>
                <flux:text class="text-sm">{{ $hint }}</flux:text>
                <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                    @forelse ($list as $shop)
                        <a href="{{ route('admin.shops.show', $shop->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700/40" wire:navigate wire:key="{{ $title }}-{{ $shop->id }}">
                            <span>
                                <span class="font-medium">{{ $shop->name }}</span>
                                <span class="block text-xs text-zinc-500">{{ $shop->owner->email }}</span>
                            </span>
                            <span class="text-xs text-zinc-500">{{ $when($shop) }}</span>
                        </a>
                    @empty
                        <div class="px-4 py-6 text-center text-sm text-zinc-500">None.</div>
                    @endforelse
                </div>
            </section>
        @endforeach

        <section>
            <flux:heading size="lg">Cancellations</flux:heading>
            <flux:text class="text-sm">With the reason they chose in Stripe's billing portal, if they gave one.</flux:text>
            @if ($reasons->isNotEmpty())
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach ($reasons as $reason => $total)
                        <flux:badge size="sm">{{ $reasonLabels[$reason] ?? $reason }}: {{ $total }}</flux:badge>
                    @endforeach
                </div>
            @endif
            <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @forelse ($cancellations as $shop)
                    <a href="{{ route('admin.shops.show', $shop->id) }}" class="block px-4 py-3 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700/40" wire:navigate wire:key="cancel-{{ $shop->id }}">
                        <span class="flex items-center justify-between gap-3">
                            <span class="font-medium">{{ $shop->name }}</span>
                            <span class="text-xs text-zinc-500">{{ $shop->subscription_status === 'canceled' ? 'Cancelled' : 'Cancelling' }} {{ $shop->canceled_at->format('j M') }}</span>
                        </span>
                        <span class="block text-xs text-zinc-500">
                            {{ $shop->cancel_reason ? ($reasonLabels[$shop->cancel_reason] ?? $shop->cancel_reason) : 'No reason given' }}{{ $shop->cancel_comment ? ': “'.$shop->cancel_comment.'”' : '' }}
                        </span>
                    </a>
                @empty
                    <div class="px-4 py-6 text-center text-sm text-zinc-500">No cancellations.</div>
                @endforelse
            </div>
        </section>
    </div>
</div>
