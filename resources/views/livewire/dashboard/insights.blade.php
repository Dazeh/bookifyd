<?php

use App\Services\InsightsExport;
use App\Services\InsightsService;
use App\Services\SiteAnalytics;
use App\Support\CurrentShop;
use App\Support\Money;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use App\Livewire\Concerns\PicksInsightsRange;
use Livewire\Volt\Component;

new #[Title('Insights')] class extends Component {
    use PicksInsightsRange;

    public function with(InsightsService $insights, SiteAnalytics $analytics): array
    {
        [$range, $from, $to] = $this->insightsPeriod();
        $shop = CurrentShop::getOrFail();
        $i = $insights->forShop($shop, $range, $from, $to);

        return ['shop' => $shop, 'i' => $i, 'web' => $analytics->report($shop, $i['period'])];
    }

    protected function insightsTimezone(): string
    {
        return CurrentShop::getOrFail()->timezone;
    }

    /** Download the summary on screen, or every booking in the period. */
    public function export(string $what, InsightsService $insights, InsightsExport $export)
    {
        [$range, $from, $to] = $this->insightsPeriod();
        $shop = CurrentShop::getOrFail();

        if ($what === 'bookings') {
            $period = $insights->period($range, $shop->timezone, $from, $to);

            return $export->download($this->exportName(Str::slug($shop->name).'-bookings', $period), $export->shopBookings($shop, $period));
        }

        $i = $insights->forShop($shop, $range, $from, $to);

        return $export->download($this->exportName(Str::slug($shop->name).'-insights', $i['period']), $export->shopSummary($shop, $i));
    }
}; ?>

@php
    $money = fn ($v) => $shop->formatMoney((int) $v);
    $vs = $i['period']['compare'];
    $through = $i['period']['end']->isToday() ? 'today' : $i['period']['end']->format('j M Y');
    // Each team member's bar in their calendar colour, so they match the diary.
    $staffColors = $shop->staff()->pluck('color', 'name')->all();
    $card = 'min-w-0 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700';
@endphp

{{--
    Read top to bottom: how much you earned → how it moved over time → what and who earned it
    → when you're busy → how your website brings clients in.
    Colour by topic: violet for bookings and money, orange for the website.
--}}
<div class="space-y-8">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Insights</flux:heading>
            <flux:subheading>
                What you've earned from bookings, {{ $i['period']['start']->format('j M Y') }} to {{ $through }}.
                Cancellations and no-shows aren't counted.
            </flux:subheading>
        </div>

        {{-- One filter for the whole page --}}
        @include('partials.insights-range', ['exports' => ['summary' => 'Summary (figures on this page)', 'bookings' => 'Every booking in this period']])
    </div>

    <div class="space-y-8 transition-opacity" wire:loading.class="opacity-50">
        {{-- Headline figures: money first, then the bookings behind it --}}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-charts.stat class="sm:col-span-2" hero icon="banknotes" tone="violet" label="Earned" :value="$money($i['revenue'])" :change="$i['revenueChange']"
                :hint="$vs.' · '.$i['bookings'].' '.Str::plural('booking', $i['bookings'])" />
            <x-charts.stat icon="calendar-days" tone="violet" label="Bookings" :value="number_format($i['bookings'])" :change="$i['bookingsChange']" :hint="$vs" />
            <x-charts.stat icon="receipt-percent" tone="violet" label="Average booking" :value="$money($i['average'])" :change="$i['averageChange']" :hint="$vs" />
            <x-charts.stat icon="user-plus" tone="violet" label="New clients" :value="number_format($i['newClients'])" :change="$i['newClientsChange']" :hint="$vs" />
            <x-charts.stat icon="sparkles" tone="violet" label="Add-on sales" :value="$money($i['addOnRevenue'])" :change="$i['addOnChange']"
                :hint="$i['addOnUptake'].'% of bookings included an extra'" />
            <x-charts.stat icon="clock" tone="violet" label="Booked ahead" :value="$money($i['aheadValue'])"
                :hint="$i['aheadCount'].' upcoming '.Str::plural('appointment', $i['aheadCount'])" />
            <x-charts.stat icon="x-circle" label="Cancelled or no-show" :value="$i['lostRate'].'%'"
                :hint="$i['lostCount'].' '.Str::plural('booking', $i['lostCount']).' · '.$money($i['lostValue']).' not earned'" />
        </div>

        {{-- Earnings over time --}}
        <section class="{{ $card }}">
            <flux:heading size="lg">Earnings by {{ $i['period']['bucket'] }}</flux:heading>
            <flux:text class="mb-5 text-sm">Value of bookings that went ahead, by appointment date.</flux:text>
            <x-charts.columns :points="$i['series']" color="var(--viz-money)" :format="fn ($v) => Money::compact((int) $v, $shop->currency)" :min-step="100" title="Earnings by {{ $i['period']['bucket'] }}" />
        </section>

        {{-- What and who earned it --}}
        <div class="grid gap-6 lg:grid-cols-2">
            <section class="{{ $card }}">
                <flux:heading size="lg">Top services</flux:heading>
                <flux:text class="mb-4 text-sm">Extras are counted under their own name.</flux:text>
                <x-charts.bars :rows="$i['byService']" color="var(--viz-money)" title="Earnings by service" empty="No bookings in this period yet." />
            </section>

            <section class="{{ $card }}">
                <flux:heading size="lg">By team member</flux:heading>
                <flux:text class="mb-4 text-sm">Who the bookings were with, in their calendar colour.</flux:text>
                <x-charts.bars :rows="$i['byStaff']" color="var(--viz-money)" :colors="$staffColors" title="Earnings by team member" empty="No bookings in this period yet." />
            </section>
        </div>

        {{-- When --}}
        <section class="{{ $card }}">
            <flux:heading size="lg">Busiest times</flux:heading>
            <flux:text class="mb-4 text-sm">When your appointments start. Handy for planning staff and offers on quiet days.</flux:text>
            <x-charts.heatmap :data="$i['heatmap']" />
        </section>

        {{-- Website visitors (App\Services\SiteAnalytics) --}}
        <section class="{{ $card }} space-y-6">
            <div class="flex items-start gap-3">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-orange-100 text-orange-700 dark:bg-orange-500/15 dark:text-orange-300"><flux:icon.globe-alt variant="mini" /></span>
                <div>
                    <flux:heading size="lg">Your website</flux:heading>
                    <flux:text class="text-sm">
                        People who visited <flux:link :href="$shop->bookingUrl()" target="_blank">your booking site</flux:link>. Counted without cookies; visits by you and your team aren't included.
                    </flux:text>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-charts.stat icon="users" tone="orange" label="Visitors" :value="number_format($web['visitors'])" :change="$web['visitorsChange']" :hint="$vs" />
                <x-charts.stat icon="document-text" tone="orange" label="Page views" :value="number_format($web['views'])" :change="$web['viewsChange']" :hint="$vs" />
                <x-charts.stat icon="cursor-arrow-rays" tone="orange" label="Started booking" :value="$web['startRate'].'%'"
                    :hint="number_format($web['starts']).' '.Str::plural('visitor', $web['starts']).' picked a service'" />
                <x-charts.stat icon="check-badge" tone="orange" label="Booked online" :value="$web['bookRate'].'%'" :change="$web['booksChange']"
                    :hint="number_format($web['books']).' '.Str::plural('booking', $web['books']).' from the website'" />
            </div>

            <div>
                <flux:heading>Visitors by {{ $i['period']['bucket'] }}</flux:heading>
                <flux:text class="mb-4 text-sm">Each person counts once a day.</flux:text>
                <x-charts.columns :points="$web['series']" color="var(--viz-web)" title="Visitors by {{ $i['period']['bucket'] }}" />
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="min-w-0">
                    <flux:heading>Where they came from</flux:heading>
                    <flux:text class="mb-4 text-sm">Add your <flux:link :href="route('dashboard.website', ['tab' => 'sharing'])" wire:navigate>tracked links</flux:link> to Instagram and TikTok to see those properly.</flux:text>
                    <x-charts.bars :rows="$web['sources']" color="var(--viz-web)" title="Visitors by source" empty="No visitors in this period yet." />
                </div>
                <div class="min-w-0">
                    <flux:heading>Device</flux:heading>
                    <flux:text class="mb-4 text-sm">Phone, tablet or computer.</flux:text>
                    <x-charts.bars :rows="$web['devices']" color="var(--viz-web)" title="Visitors by device" empty="No visitors in this period yet." />
                </div>
                <div class="min-w-0">
                    <flux:heading>Country</flux:heading>
                    <flux:text class="mb-4 text-sm">Where they were browsing from.</flux:text>
                    <x-charts.bars :rows="$web['countries']" color="var(--viz-web)" title="Visitors by country" empty="No visitors in this period yet." />
                </div>
            </div>
        </section>
    </div>
</div>
