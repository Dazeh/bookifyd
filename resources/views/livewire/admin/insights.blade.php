<?php

use App\Services\BillingService;
use App\Services\InsightsExport;
use App\Services\InsightsService;
use App\Support\Money;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use App\Livewire\Concerns\PicksInsightsRange;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Insights')] class extends Component {
    use PicksInsightsRange;

    public function with(InsightsService $insights, BillingService $billing): array
    {
        return ['i' => $this->figures($insights, $billing), 'billing' => $billing->enabled()];
    }

    /** Download the summary on screen, or the subscription payments in the period. */
    public function export(string $what, InsightsService $insights, BillingService $billing, InsightsExport $export)
    {
        if ($what === 'payments') {
            [$range, $from, $to] = $this->insightsPeriod();
            $period = $insights->period($range, $this->insightsTimezone(), $from, $to);

            return $export->download($this->exportName('subscription-payments', $period), $export->platformPayments($period));
        }

        $i = $this->figures($insights, $billing);

        return $export->download($this->exportName('platform-insights', $i['period']), $export->platformSummary($i));
    }

    private function figures(InsightsService $insights, BillingService $billing): array
    {
        [$range, $from, $to] = $this->insightsPeriod();
        $currency = rescue(fn () => $billing->prices()['currency'] ?? null, report: false) ?? 'gbp';

        return $insights->forPlatform($range, $currency, $billing->monthlyRecurringRevenue(), $from, $to);
    }

    protected function insightsTimezone(): string
    {
        return 'Europe/London';
    }
}; ?>

@php
    $money = fn ($v) => Money::format((int) $v, $i['currency']);
    $compact = fn ($v) => Money::compact((int) $v, $i['currency']);
    $vs = $i['period']['compare'];
    $through = $i['period']['end']->isToday() ? 'today' : $i['period']['end']->format('j M Y');
    $bucket = $i['period']['bucket'];
@endphp

<div class="space-y-8">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Insights</flux:heading>
            <flux:subheading>Platform earnings and activity, {{ $i['period']['start']->format('j M Y') }} to {{ $through }}.</flux:subheading>
        </div>

        {{-- One filter for the whole page --}}
        @include('partials.insights-range', ['exports' => ['summary' => 'Summary (figures on this page)', 'payments' => 'Subscription payments in this period']])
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
