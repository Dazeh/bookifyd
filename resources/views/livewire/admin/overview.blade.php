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
        $states = collect(Shop::BILLING_STATES)->map(fn ($meta, $state) => Shop::inBillingState($state)->count());
        $prices = rescue(fn () => $billing->prices(), report: true);
        $since = now()->subDays(30);

        // Monthly recurring revenue from paying shops, each at the prices it's on.
        $mrr = $prices ? (int) Shop::inBillingState('active')->get(['id', 'billed_extra_barbers', 'plan_base_amount', 'plan_extra_amount'])
            ->sum(fn ($shop) => ($shop->plan_base_amount ?? $prices['base']) + $shop->billed_extra_barbers * ($shop->plan_extra_amount ?? $prices['extra'])) : null;

        return [
            'billing' => $billing->enabled(),
            'states' => $states,
            'totalShops' => Shop::count(),
            'liveShops' => Shop::published()->count(),
            'mrr' => $mrr !== null ? Money::format($mrr, $prices['currency']) : null,
            'newShops' => Shop::where('created_at', '>=', $since)->count(),
            'newUsers' => User::where('created_at', '>=', $since)->count(),
            'bookings' => Booking::where('created_at', '>=', $since)->count(),
            'attention' => Shop::with('owner')
                ->where(fn ($q) => $q
                    ->whereIn('id', Shop::inBillingState('grace')->select('id'))
                    ->orWhereIn('id', Shop::inBillingState('suspended')->select('id')))
                ->orderByDesc('payment_failed_at')->take(10)->get(),
            'recent' => Shop::with('owner')->latest()->take(8)->get(),
        ];
    }
}; ?>

<div class="space-y-8">
    <flux:heading size="xl">Platform overview</flux:heading>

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
