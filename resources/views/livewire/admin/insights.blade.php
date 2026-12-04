<?php

use App\Services\BillingService;
use App\Services\InsightsService;
use App\Support\Money;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Insights')] class extends Component {
    #[Url(except: '30d')]
    public string $range = '30d';

    public function with(InsightsService $insights, BillingService $billing): array
    {
        if (! array_key_exists($this->range, InsightsService::RANGES)) {
            $this->range = '30d';
        }

        $currency = rescue(fn () => $billing->prices()['currency'] ?? null, report: false) ?? 'gbp';

        return [
            'i' => $insights->forPlatform($this->range, $currency, $billing->monthlyRecurringRevenue()),
            'billing' => $billing->enabled(),
        ];
    }
}; ?>

@php
    $money = fn ($v) => Money::format((int) $v, $i['currency']);
    $compact = fn ($v) => Money::compact((int) $v, $i['currency']);
    $vs = 'vs previous '.InsightsService::RANGES[$range];
    $bucket = $i['period']['bucket'];
@endphp

<div class="space-y-8">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Insights</flux:heading>
            <flux:subheading>Platform earnings and activity, {{ $i['period']['start']->format('j M Y') }} to today.</flux:subheading>
        </div>

        <div class="inline-flex rounded-lg border border-zinc-200 p-0.5 dark:border-zinc-700" role="group" aria-label="Period">
            @foreach (InsightsService::RANGES as $key => $label)
                <button type="button" wire:click="$set('range', '{{ $key }}')" aria-pressed="{{ $range === $key ? 'true' : 'false' }}"
                    @class([
                        'rounded-md px-3 py-1.5 text-sm font-medium transition',
                        'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' => $range === $key,
                        'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-white/10' => $range !== $key,
                    ])>{{ $label }}</button>
            @endforeach
        </div>
    </div>

    <div class="space-y-8 transition-opacity" wire:loading.class="opacity-50">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-charts.stat class="sm:col-span-2" hero label="Subscription income" :value="$money($i['income'])" :change="$i['incomeChange']"
                :hint="$vs.' · paid invoices'" />
            <x-charts.stat label="Monthly recurring revenue" :value="$i['mrr'] !== null ? $money($i['mrr']) : '—'" :hint="$billing ? 'paying shops today' : 'Billing is off'" />
            <x-charts.stat label="New shops" :value="number_format($i['newShops'])" :change="$i['newShopsChange']" :hint="$vs" />
            <x-charts.stat label="Booked through shops" :value="$money($i['gmv'])" :change="$i['gmvChange']" :hint="$vs" />
            <x-charts.stat label="Bookings" :value="number_format($i['bookings'])" :change="$i['bookingsChange']" :hint="$vs" />
            <x-charts.stat label="Deposits taken" :value="$money($i['deposits'])" hint="paid online to shops" />
        </div>

        @if ($i['otherCurrencyShops'])
            <flux:text class="text-xs">Booking figures only include shops that charge in {{ strtoupper($i['currency']) }} ({{ $i['otherCurrencyShops'] }} {{ Str::plural('shop', $i['otherCurrencyShops']) }} use another currency).</flux:text>
        @endif

        <section class="min-w-0 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">Subscription income by {{ $bucket }}</flux:heading>
            <flux:text class="mb-5 text-sm">
                Paid shop invoices, recorded from Stripe.
                @if ($i['income'] === 0) Run <code>php artisan billing:import-invoices</code> once to bring in payments from before this was set up. @endif
            </flux:text>
            <x-charts.columns :points="$i['incomeSeries']" :format="$compact" :min-step="100" title="Subscription income by {{ $bucket }}" />
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="min-w-0 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading size="lg">Booked through shops</flux:heading>
                <flux:text class="mb-5 text-sm">Value of bookings that went ahead, by appointment date.</flux:text>
                <x-charts.columns :points="$i['gmvSeries']" :format="$compact" :min-step="100" title="Booking value by {{ $bucket }}" />
            </section>

            <section class="min-w-0 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading size="lg">New shops</flux:heading>
                <flux:text class="mb-5 text-sm">Shops created each {{ $bucket }}.</flux:text>
                <x-charts.columns :points="$i['signupSeries']" title="New shops by {{ $bucket }}" />
            </section>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="min-w-0 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading size="lg">Top shops</flux:heading>
                <flux:text class="mb-4 text-sm">By value of bookings in this period.</flux:text>
                <x-charts.bars :rows="$i['topShops']" title="Top shops by booking value" empty="No bookings in this period yet." />
            </section>

            <section class="min-w-0 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading size="lg">Live shops by type</flux:heading>
                <flux:text class="mb-4 text-sm">Published shops today.</flux:text>
                <x-charts.bars :rows="$i['byType']" title="Published shops by type" empty="No published shops yet." />
            </section>
        </div>
    </div>
</div>
