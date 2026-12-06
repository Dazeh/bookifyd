<?php

use App\Models\Shop;
use App\Services\StripeService;
use App\Support\CurrentShop;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

/**
 * Step 1 of "Payments & deposits" on Settings: connecting the shop's own Stripe account.
 * Stripe setup opens in another tab, so when the owner comes back to this one we re-check
 * and update without a reload, and tell the Settings page so the rest of it catches up.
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
        $was = (bool) $shop->stripe_charges_enabled;

        // Usually the Stripe return page (or webhook) has already updated the shop.
        // If they closed Stripe's tab early, ask Stripe directly, at most every 15 seconds.
        if ($shop->stripe_account_id && ! $shop->stripe_charges_enabled
            && RateLimiter::attempt("stripe-status:{$shop->id}", 1, fn () => true, 15)) {
            rescue(fn () => $stripe->refreshAccountStatus($shop), report: true);
        }

        unset($this->shop);   // re-read on render

        if ($was !== (bool) $this->shop->stripe_charges_enabled) {
            $this->dispatch('stripe-status-changed');
        }
    }
}; ?>

<div x-data x-on:visibilitychange.document="if (! document.hidden) $wire.check()">
    @if ($this->shop->stripe_charges_enabled)
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-lg border border-green-200 bg-green-50 p-4 dark:border-green-900 dark:bg-green-950/30">
            <div class="flex items-start gap-3">
                <flux:icon.check-circle variant="solid" class="mt-0.5 size-6 shrink-0 text-green-600" />
                <div>
                    <div class="font-medium">Stripe is connected</div>
                    <flux:text class="text-sm">Deposits are paid straight into your Stripe account, and Stripe pays them out to your bank.</flux:text>
                </div>
            </div>
            <flux:button icon="arrow-top-right-on-square" :href="route('dashboard.stripe.dashboard')" target="_blank">Open Stripe dashboard</flux:button>
        </div>
    @else
        @php($started = (bool) $this->shop->stripe_account_id)
        <div class="rounded-lg border-2 border-dashed border-violet-300 p-5 dark:border-violet-800">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="max-w-md">
                    <div class="flex items-center gap-2">
                        <div class="font-medium">{{ $started ? 'Finish setting up Stripe' : 'Connect a Stripe account' }}</div>
                    </div>
                    <flux:text class="mt-1 text-sm">
                        {{ $started
                            ? "You've started, but Stripe still needs a few details before it can take payments for you. Pick up where you left off."
                            : 'Stripe takes the card payments and pays deposits straight into your bank. It\'s free to connect; Stripe takes its usual card fee from each payment.' }}
                    </flux:text>
                </div>
                <flux:button variant="primary" icon="banknotes" :href="route('dashboard.stripe.connect')" target="_blank">{{ $started ? 'Continue Stripe setup' : 'Connect Stripe' }}</flux:button>
            </div>

            <div class="mt-4 grid gap-3 border-t border-zinc-200 pt-4 text-sm sm:grid-cols-3 dark:border-zinc-700">
                <div class="flex gap-2"><flux:icon.clock class="size-5 shrink-0 text-zinc-400" /><span>About 5 minutes</span></div>
                <div class="flex gap-2"><flux:icon.identification class="size-5 shrink-0 text-zinc-400" /><span>Have photo ID and your bank details ready</span></div>
                <div class="flex gap-2"><flux:icon.arrow-path class="size-5 shrink-0 text-zinc-400" /><span>Opens in a new tab. Come back here after: this page updates by itself</span></div>
            </div>
        </div>
    @endif
</div>
