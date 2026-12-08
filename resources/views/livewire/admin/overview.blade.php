<?php

use App\Models\Booking;
use App\Models\Shop;
use App\Models\User;
use App\Services\BillingService;
use App\Support\Money;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Admin')] class extends Component {
    public function with(BillingService $billing): array
    {
        $states = collect(Shop::BILLING_STATES)->map(fn ($meta, $state) => Shop::real()->inBillingState($state)->count());
        $prices = rescue(fn () => $billing->prices(), report: true);
        $since = now()->subDays(30);

        $mrr = $billing->monthlyRecurringRevenue();

        return [
            'billing' => $billing->enabled(),
            'states' => $states,
            'totalShops' => Shop::real()->count(),
            'liveShops' => Shop::real()->published()->count(),
            'mrr' => $mrr !== null ? Money::format($mrr, $prices['currency']) : null,
            'newShops' => Shop::real()->where('created_at', '>=', $since)->count(),
            'newUsers' => User::where('created_at', '>=', $since)->count(),
            'bookings' => Booking::whereIn('shop_id', Shop::real()->select('id'))->where('created_at', '>=', $since)->count(),
            'attention' => Shop::real()->with('owner')
                ->where(fn ($q) => $q
                    ->whereIn('id', Shop::real()->inBillingState('grace')->select('id'))
                    ->orWhereIn('id', Shop::real()->inBillingState('suspended')->select('id')))
                ->orderByDesc('payment_failed_at')->take(10)->get(),
            'recent' => Shop::real()->with('owner')->latest()->take(8)->get(),
            'endingSoon' => Shop::real()->inBillingState('trialing')->whereBetween('trial_ends_at', [now(), now()->addDays(7)])->count(),
            'openReports' => \App\Models\ShopReport::where('status', 'open')->count(),
            'failedEmails' => \App\Models\EmailLog::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
            'schedulerDown' => ! (($beat = \App\Support\Health::get('scheduler')) && $beat['at']->gt(now()->subMinutes(3))),
        ];
    }
}; ?>

<div class="space-y-8">
    <flux:heading size="xl">Platform overview</flux:heading>

    @if ($schedulerDown || $failedEmails || $openReports || $endingSoon)
        <div class="grid gap-3 md:grid-cols-2">
            @if ($schedulerDown)
                <flux:callout icon="exclamation-triangle" variant="danger" heading="The scheduler isn't running">
                    <flux:callout.text>Emails and reminders won't send. <flux:link :href="route('admin.system')" wire:navigate>System health</flux:link></flux:callout.text>
                </flux:callout>
            @endif
            @if ($failedEmails)
                <flux:callout icon="envelope" variant="danger" heading="{{ $failedEmails }} {{ Str::plural('email', $failedEmails) }} failed today">
                    <flux:callout.text><flux:link :href="route('admin.emails', ['status' => 'failed'])" wire:navigate>See the email log</flux:link></flux:callout.text>
                </flux:callout>
            @endif
            @if ($openReports)
                <flux:callout icon="flag" variant="warning" heading="{{ $openReports }} open {{ Str::plural('report', $openReports) }}">
                    <flux:callout.text><flux:link :href="route('admin.review')" wire:navigate>Review them</flux:link></flux:callout.text>
                </flux:callout>
            @endif
            @if ($endingSoon)
                <flux:callout icon="clock" variant="secondary" heading="{{ $endingSoon }} {{ Str::plural('trial', $endingSoon) }} ending this week">
                    <flux:callout.text><flux:link :href="route('admin.growth')" wire:navigate>See who</flux:link></flux:callout.text>
                </flux:callout>
            @endif
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['Shops', $totalShops, "$liveShops live"],
            ['Monthly revenue', $mrr ?? '—', $billing ? $states['active'].' paying, '.$states['trialing'].' on trial' : 'Billing is off'],
            ['Bookings', number_format($bookings), 'made in the last 30 days'],
            ['New sign-ups', $newShops, "shops in 30 days, $newUsers new users"],
        ] as [$label, $value, $hint])
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:text class="text-sm">{{ $label }}</flux:text>
                <div class="mt-1 text-2xl font-semibold tabular-nums">{{ $value }}</div>
                <flux:text class="mt-1 text-xs">{{ $hint }}</flux:text>
            </div>
        @endforeach
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach (\App\Models\Shop::BILLING_STATES as $state => [$label, $color])
            @if ($states[$state] || in_array($state, ['active', 'trialing']))
                <a href="{{ route('admin.shops', ['state' => $state]) }}" wire:navigate>
                    <flux:badge :color="$color">{{ $label }}: {{ $states[$state] }}</flux:badge>
                </a>
            @endif
        @endforeach
    </div>

    <div class="grid gap-8 lg:grid-cols-2">
        <section>
            <flux:heading size="lg">Needs attention</flux:heading>
            <flux:text class="text-sm">Failed payments and suspended shops.</flux:text>
            <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @forelse ($attention as $shop)
                    <a href="{{ route('admin.shops.show', $shop->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700/40" wire:navigate>
                        <span>
                            <span class="font-medium">{{ $shop->name }}</span>
                            <span class="block text-xs text-zinc-500">{{ $shop->owner->email }}</span>
                        </span>
                        <x-admin.state-badge :shop="$shop" />
                    </a>
                @empty
                    <div class="px-4 py-8 text-center text-sm text-zinc-500">Nothing needs attention.</div>
                @endforelse
            </div>
        </section>

        <section>
            <flux:heading size="lg">Newest shops</flux:heading>
            <flux:text class="text-sm">The latest businesses to sign up.</flux:text>
            <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @forelse ($recent as $shop)
                    <a href="{{ route('admin.shops.show', $shop->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700/40" wire:navigate>
                        <span>
                            <span class="font-medium">{{ $shop->name }}</span>
                            <span class="block text-xs text-zinc-500">{{ $shop->created_at->diffForHumans() }} · {{ $shop->owner->email }}</span>
                        </span>
                        <x-admin.state-badge :shop="$shop" />
                    </a>
                @empty
                    <div class="px-4 py-8 text-center text-sm text-zinc-500">No shops yet.</div>
                @endforelse
            </div>
        </section>
    </div>
</div>
