<?php

use App\Models\Shop;
use App\Services\BillingService;
use App\Support\CurrentShop;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Billing')] class extends Component {
    #[Computed]
    public function shop(): Shop
    {
        return CurrentShop::getOrFail();
    }

    public function with(BillingService $billing): array
    {
        $shop = $this->shop;
        $prices = rescue(fn () => $billing->pricesFor($shop), report: true);   // page still works if Stripe is unreachable

        return [
            'enabled' => $billing->enabled(),
            'state' => $shop->billingState(),
            'isOwner' => $shop->owner_id === auth()->id(),
            'prices' => $prices,
            'barbers' => $billing->barberCount($shop),
            'extra' => $billing->extraBarbers($shop),
            'included' => config('billing.included_barbers'),
            'total' => $prices ? $prices['base'] + $billing->extraBarbers($shop) * $prices['extra'] : null,
            'money' => fn (int $minor) => Money::format($minor, $prices['currency'] ?? 'gbp'),
            'trialDays' => $trialDays = $billing->trialDaysFor($shop),
            'trialAvailable' => ! $shop->trial_ends_at && $trialDays > 0,
            'referrals' => $billing->referralsEnabled(),
            'invitedBy' => $billing->referralsEnabled() ? $shop->referredBy?->referrer : null,
            'priceChange' => \App\Models\PriceChange::pendingFor($shop),
            'offer' => $billing->offerFor($shop),
        ];
    }
}; ?>

<div class="max-w-2xl space-y-8">
    <div>
        <flux:heading size="xl">Billing</flux:heading>
        <flux:subheading>Your {{ config('app.name') }} subscription for {{ $this->shop->name }}.</flux:subheading>
    </div>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
    @endif
    @if (session('error'))
        <flux:callout variant="danger" icon="x-circle" :heading="session('error')" />
    @endif

    @if ($this->shop->suspended_at)
        <flux:callout icon="pause-circle" variant="danger" heading="Your account has been paused">
            <flux:callout.text>
                {{ $this->shop->suspension_reason ?: 'Your website is offline and the dashboard is locked.' }}
                Please get in touch with {{ config('app.name') }} to sort it out.
            </flux:callout.text>
        </flux:callout>
    @elseif ($this->shop->billing_exempt)
        <flux:callout icon="gift" variant="success" heading="Your account is free. There's nothing to pay." />
    @elseif (! $enabled)
        <flux:callout icon="information-circle" heading="Billing isn't switched on yet, so everything is free for now." />
    @else
        {{-- Where they stand --}}
        @switch($state)
            @case('none')
                <flux:callout icon="sparkles" heading="{{ $trialAvailable ? 'Start your '.$trialDays.'-day free trial' : 'Choose your plan' }}">
                    <flux:callout.text>
                        @if ($trialAvailable)
                            Add a card to get started. You won't be charged until {{ now()->addDays($trialDays)->format('j F') }}, and you can cancel any time before then.
                            @if ($invitedBy)
                                That includes an extra {{ config('billing.referral_bonus_days') }} days because {{ $invitedBy->name }} invited you.
                            @endif
                        @else
                            Subscribe to use your dashboard and keep your website online.
                        @endif
                    </flux:callout.text>
                </flux:callout>
                <livewire:billing.signup-code />
                @break
            @case('trialing')
                <flux:callout icon="clock" variant="secondary" heading="Free trial: {{ (int) now()->diffInDays($this->shop->trial_ends_at, absolute: true) }} days left">
                    <flux:callout.text>
                        Your first payment is taken on {{ $this->shop->trial_ends_at->format('j F Y') }}. Cancel before then and you won't be charged.
                        @if ($offer)
                            Your sign-up offer, {{ lcfirst($offer) }}, starts with that payment.
                        @endif
                    </flux:callout.text>
                </flux:callout>
                @break
            @case('active')
                <flux:callout icon="check-circle" variant="success" heading="Your subscription is active">
                    @if ($this->shop->subscription_renews_at)
                        <flux:callout.text>Next payment on {{ $this->shop->subscription_renews_at->format('j F Y') }}.</flux:callout.text>
                    @endif
                    @if ($this->shop->discount_label)
                        <flux:callout.text>
                            Discount: {{ $this->shop->discount_label }}{{ $this->shop->discount_ends_at ? ', until '.$this->shop->discount_ends_at->format('j F Y') : '' }}.
                        </flux:callout.text>
                    @endif
                </flux:callout>
                @break
            @case('grace')
                <flux:callout icon="exclamation-triangle" variant="warning" heading="Your last payment failed">
                    <flux:callout.text>We'll keep trying your card. Please update it by {{ $this->shop->graceEndsAt()->format('j F') }}, or your website will be paused until the payment goes through.</flux:callout.text>
                </flux:callout>
                @break
            @case('suspended')
                <flux:callout icon="pause-circle" variant="danger" heading="Your website is paused">
                    <flux:callout.text>
                        @if ($this->shop->subscription_status === 'canceled')
                            Your subscription has ended. Subscribe again to reopen your dashboard and put your website back online. Everything is still here.
                        @else
                            We couldn't take payment. Update your card and your website comes straight back.
                        @endif
                    </flux:callout.text>
                </flux:callout>
                @break
        @endswitch

        @if ($priceChange)
            <flux:callout icon="megaphone" variant="secondary" heading="Prices change on {{ $priceChange->effective_at->format('j F Y') }}">
                <flux:callout.text>
                    From your first payment after that date the plan is {{ $priceChange->money($priceChange->base_amount) }} a month,
                    plus {{ $priceChange->money($priceChange->extra_amount) }} for each extra team member.
                </flux:callout.text>
            </flux:callout>
        @endif

        {{-- The plan --}}
        @if ($prices)
            <section class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading size="lg">Your plan</flux:heading>
                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt>Monthly plan <span class="text-zinc-500">(includes {{ $included }} {{ Str::plural('team member', $included) }})</span></dt>
                        <dd>{{ $money($prices['base']) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt>Extra team members <span class="text-zinc-500">({{ $extra }} × {{ $money($prices['extra']) }})</span></dt>
                        <dd>{{ $money($extra * $prices['extra']) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-t border-zinc-200 pt-2 font-semibold dark:border-zinc-700">
                        <dt>Total per month</dt>
                        <dd>{{ $money($total) }}</dd>
                    </div>
                </dl>
                <flux:text class="mt-4 text-sm">
                    You have {{ $barbers }} bookable {{ Str::plural('team member', $barbers) }}. Each one beyond {{ $included }} adds {{ $money($prices['extra']) }} a month;
                    adding or removing someone mid-month is charged or credited for just the days left.
                </flux:text>
            </section>
        @endif

        {{-- Actions --}}
        @if ($isOwner)
            <div class="flex flex-wrap gap-3">
                @if (in_array($state, ['none', 'suspended']) && $this->shop->subscription_status !== 'past_due' && $this->shop->subscription_status !== 'unpaid')
                    <flux:button variant="primary" :href="route('dashboard.billing.checkout')">
                        {{ $state === 'none' && $trialAvailable ? 'Add card and start free trial' : 'Subscribe' }}
                    </flux:button>
                @endif
                @if ($this->shop->billing_customer_id && $state !== 'none')
                    <flux:button :variant="in_array($state, ['grace', 'suspended']) ? 'primary' : 'filled'" icon="credit-card" :href="route('dashboard.billing.portal')">
                        {{ in_array($state, ['grace', 'suspended']) ? 'Update card' : 'Manage card, invoices and cancellation' }}
                    </flux:button>
                @endif
            </div>
        @else
            <flux:text>Only the owner of {{ $this->shop->name }} can manage billing.</flux:text>
        @endif

        @if ($isOwner && $referrals && in_array($state, ['trialing', 'active', 'grace'], true))
            <flux:callout icon="gift" variant="secondary">
                <flux:callout.heading>Get a month free</flux:callout.heading>
                <flux:callout.text>
                    Invite another business. When they start paying, a month comes off your bill.
                    <flux:link :href="route('dashboard.referrals')" wire:navigate>Get your invite link</flux:link>
                </flux:callout.text>
            </flux:callout>
        @endif
    @endif
</div>
