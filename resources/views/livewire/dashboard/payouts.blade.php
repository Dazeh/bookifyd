<?php

use App\Models\Shop;
use App\Services\StripeService;
use App\Support\CurrentShop;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

/**
 * The Payouts box on Settings. Stripe setup opens in another tab, so when the owner
 * comes back to this one we re-check and update the box without a reload.
 */
new class extends Component {
    #[Computed]
    public function shop(): Shop
    {
        return CurrentShop::getOrFail();
    }

    /** Called when the tab becomes visible again. */
    public function check(StripeService $stripe): void
    {
        $shop = $this->shop;

        // Usually the Stripe return page (or webhook) has already updated the shop.
        // If they closed Stripe's tab early, ask Stripe directly, at most every 15 seconds.
        if ($shop->stripe_account_id && ! $shop->stripe_charges_enabled
            && RateLimiter::attempt("stripe-status:{$shop->id}", 1, fn () => true, 15)) {
            rescue(fn () => $stripe->refreshAccountStatus($shop), report: true);
        }

        unset($this->shop);   // re-read on render
    }
}; ?>

<section class="space-y-3 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700"
    x-data
    x-on:visibilitychange.document="if (! document.hidden) $wire.check()">
    <flux:heading size="lg">Payouts</flux:heading>
    @if ($this->shop->stripe_charges_enabled)
        <flux:text>Stripe is connected. Deposits are paid straight into your Stripe account.</flux:text>
        <flux:button icon="arrow-top-right-on-square" :href="route('dashboard.stripe.dashboard')" target="_blank">Open Stripe dashboard</flux:button>
    @else
        <flux:text>Connect a Stripe account so deposits are paid directly to you. Until you do, deposits are collected by {{ config('app.name') }} on your behalf.</flux:text>
        <flux:button variant="primary" icon="banknotes" :href="route('dashboard.stripe.connect')" target="_blank">{{ $this->shop->stripe_account_id ? 'Continue Stripe setup' : 'Connect Stripe' }}</flux:button>
    @endif
</section>
