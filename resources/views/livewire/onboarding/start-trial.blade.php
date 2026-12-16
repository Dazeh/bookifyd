<?php

use App\Models\Shop;
use App\Services\BillingService;
use App\Support\CurrentShop;
use App\Support\Money;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/** The last step of setting up a new business: add a card to start the free trial. */
new #[Layout('components.layouts.onboarding'), Title('Start your free trial')] class extends Component {
    public Shop $shop;

    public function mount(): void
    {
        $this->shop = CurrentShop::getOrFail();

        // Only for an owner who hasn't subscribed yet; everyone else has the usual Billing page.
        if (! $this->shop->needsFirstSubscription() || $this->shop->owner_id !== auth()->id()) {
            $this->redirectRoute($this->shop->isSubscribed() ? 'dashboard' : 'dashboard.billing', navigate: true);
        }
    }

    public function with(BillingService $billing): array
    {
        $prices = rescue(fn () => $billing->pricesFor($this->shop), report: true);
        $trialDays = $billing->trialDaysFor($this->shop);

        return [
            'trialDays' => $trialDays,
            'monthly' => $prices ? Money::format($prices['base'] + $billing->extraBarbers($this->shop) * $prices['extra'], $prices['currency']) : null,
            'included' => (int) config('billing.included_barbers'),
            'invitedBy' => $billing->referralsEnabled() ? $this->shop->referredBy?->referrer : null,
            'ready' => array_filter([
                ($n = $this->shop->services()->count()) ? $n.' '.str('service')->plural($n).' on your menu' : null,
                ($n = $this->shop->openingHours()->count()) ? 'Open '.$n.' '.str('day')->plural($n).' a week' : null,
                ($n = $this->shop->staff()->count()) ? $n.' '.str($this->shop->staffNoun())->plural($n).' taking bookings' : null,
                'Your booking website, ready to publish',
            ]),
        ];
    }
}; ?>

<div>
    <nav aria-label="Setup progress" class="mb-8">
        <div class="flex items-center justify-between text-sm">
            <span class="font-semibold text-brand dark:text-brand-light">Last step</span>
            <span class="text-zinc-500 dark:text-zinc-400">Free trial</span>
        </div>
        <div class="mt-3 h-1.5 rounded-full bg-brand dark:bg-brand-light"></div>
    </nav>

    <div class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm sm:p-8 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex size-12 items-center justify-center rounded-full bg-green-100 text-green-700 dark:bg-green-500/15 dark:text-green-400">
            <flux:icon.check class="size-6" />
        </div>
        <flux:heading size="xl" class="mt-5">{{ $shop->name }} is set up</flux:heading>

        <ul class="mt-5 space-y-2 text-sm">
            @foreach ($ready as $line)
                <li class="flex items-center gap-2"><flux:icon.check-circle variant="mini" class="size-5 text-green-600 dark:text-green-400" /> {{ $line }}</li>
            @endforeach
        </ul>

        <div class="mt-8 rounded-xl bg-mist p-5 text-ink dark:bg-brand/10 dark:text-white">
            @if ($trialDays > 0)
                <p class="text-lg font-semibold">Start your {{ $trialDays }}-day free trial</p>
                <p class="mt-1 text-sm">
                    Add a card to open your dashboard. You won't be charged until {{ now()->addDays($trialDays)->format('j F') }}, and you can cancel any time before then.
                    @if ($invitedBy)
                        That includes an extra {{ config('billing.referral_bonus_days') }} days because {{ $invitedBy->name }} invited you.
                    @endif
                </p>
            @else
                <p class="text-lg font-semibold">Choose your plan</p>
                <p class="mt-1 text-sm">Subscribe to open your dashboard and take bookings.</p>
            @endif
            @if ($monthly)
                <p class="mt-3 text-sm">
                    Then <span class="font-semibold">{{ $monthly }} a month</span>, including {{ $included }} {{ Str::plural('team member', $included) }}. No contract.
                </p>
            @endif
            <div class="mt-4">
                <livewire:billing.signup-code />
            </div>
        </div>

        <div class="mt-8">
            <flux:button variant="primary" class="w-full sm:w-auto" icon-trailing="arrow-right" :href="route('dashboard.billing.checkout')">
                {{ $trialDays > 0 ? 'Add card and start free trial' : 'Subscribe' }}
            </flux:button>
            <p class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">Payments are handled securely by Stripe.</p>
        </div>
    </div>
</div>
