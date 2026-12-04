<?php

use App\Services\InsightsService;
use App\Support\CurrentShop;
use App\Support\Money;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Title('Insights')] class extends Component {
    #[Url(except: '30d')]
    public string $range = '30d';

    public function with(InsightsService $insights): array
    {
        if (! array_key_exists($this->range, InsightsService::RANGES)) {
            $this->range = '30d';
        }

        $shop = CurrentShop::getOrFail();

        return ['shop' => $shop, 'i' => $insights->forShop($shop, $this->range)];
    }
}; ?>

@php
    $money = fn ($v) => $shop->formatMoney((int) $v);
    $vs = 'vs previous '.InsightsService::RANGES[$range];
@endphp

<div class="space-y-8">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Insights</flux:heading>
            <flux:subheading>
                What you've earned from bookings, {{ $i['period']['start']->format('j M Y') }} to today.
                Cancellations and no-shows aren't counted.
            </flux:subheading>
        </div>

        {{-- One filter for the whole page --}}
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
        {{-- Headline figures --}}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-charts.stat class="sm:col-span-2" hero label="Earned" :value="$money($i['revenue'])" :change="$i['revenueChange']"
                :hint="$vs.' · '.$i['bookings'].' '.Str::plural('booking', $i['bookings'])" />
            <x-charts.stat label="Average booking" :value="$money($i['average'])" :change="$i['averageChange']" :hint="$vs" />
            <x-charts.stat label="Booked ahead" :value="$money($i['aheadValue'])"
                :hint="$i['aheadCount'].' upcoming '.Str::plural('appointment', $i['aheadCount'])" />
            <x-charts.stat label="Bookings" :value="number_format($i['bookings'])" :change="$i['bookingsChange']" :hint="$vs" />
            <x-charts.stat label="Add-on sales" :value="$money($i['addOnRevenue'])" :change="$i['addOnChange']"
                :hint="$i['addOnUptake'].'% of bookings included an extra'" />
            <x-charts.stat label="New clients" :value="number_format($i['newClients'])" :change="$i['newClientsChange']" :hint="$vs" />
            <x-charts.stat label="Cancelled or no-show" :value="$i['lostRate'].'%'"
                :hint="$i['lostCount'].' '.Str::plural('booking', $i['lostCount']).' · '.$money($i['lostValue']).' not earned'" />
        </div>

        {{-- Earnings over time --}}
        <section class="min-w-0 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">Earnings by {{ $i['period']['bucket'] }}</flux:heading>
            <flux:text class="mb-5 text-sm">Value of bookings that went ahead, by appointment date.</flux:text>
            <x-charts.columns :points="$i['series']" :format="fn ($v) => Money::compact((int) $v, $shop->currency)" :min-step="100" title="Earnings by {{ $i['period']['bucket'] }}" />
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="min-w-0 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading size="lg">Top services</flux:heading>
                <flux:text class="mb-4 text-sm">Extras are counted under their own name.</flux:text>
                <x-charts.bars :rows="$i['byService']" title="Earnings by service" empty="No bookings in this period yet." />
            </section>

            <section class="min-w-0 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading size="lg">By team member</flux:heading>
                <flux:text class="mb-4 text-sm">Who the bookings were with.</flux:text>
                <x-charts.bars :rows="$i['byStaff']" title="Earnings by team member" empty="No bookings in this period yet." />
            </section>
        </div>

        <section class="min-w-0 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">Busiest times</flux:heading>
            <flux:text class="mb-4 text-sm">When your appointments start. Handy for planning staff and offers on quiet days.</flux:text>
            <x-charts.heatmap :data="$i['heatmap']" />
        </section>
    </div>
</div>
