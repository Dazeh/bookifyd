<?php

use App\Services\BillingService;
use App\Support\CurrentShop;
use App\Support\Money;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Invite a business')] class extends Component {
    public function mount(BillingService $billing): void
    {
        $shop = CurrentShop::getOrFail();
        abort_unless($shop->owner_id === auth()->id(), 403, 'Only the owner can invite other businesses.');
        abort_unless($billing->referralsEnabled(), 404);
    }

    public function with(BillingService $billing): array
    {
        $shop = CurrentShop::getOrFail();
        $prices = rescue(fn () => $billing->pricesFor($shop), report: true);
        $referrals = $shop->referrals()->with('referred:id,name,subscription_status')->latest()->get();
        $earned = $referrals->where('status', 'rewarded')->sum('credit_amount');

        return [
            'shop' => $shop,
            'link' => $shop->referralUrl(),
            'referrals' => $referrals,
            'monthly' => $prices && ! $shop->billing_exempt ? $prices['base'] + $billing->extraBarbers($shop) * $prices['extra'] : null,
            'earned' => $earned,
            'money' => fn (int $minor) => Money::format($minor, $prices['currency'] ?? $referrals->firstWhere('credit_currency')?->credit_currency ?? 'gbp'),
            'trialDays' => (int) config('billing.trial_days'),
            'bonusDays' => (int) config('billing.referral_bonus_days'),
        ];
    }
}; ?>

<div class="max-w-2xl space-y-8">
    <div>
        <flux:heading size="xl">Invite a business</flux:heading>
        <flux:subheading>Know another barber or salon? Give them a month free, and get one yourself.</flux:subheading>
    </div>

    <ol class="grid gap-3 sm:grid-cols-3">
        <li class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:icon.paper-airplane class="mb-2 size-5 text-violet-600 dark:text-violet-400" />
            <flux:heading size="sm">1. Send your link</flux:heading>
            <flux:text class="mt-1 text-sm">Share it with a business you know.</flux:text>
        </li>
        <li class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:icon.gift class="mb-2 size-5 text-violet-600 dark:text-violet-400" />
            <flux:heading size="sm">2. They get longer free</flux:heading>
            <flux:text class="mt-1 text-sm">{{ $trialDays + $bonusDays }} days free instead of {{ $trialDays }}.</flux:text>
        </li>
        <li class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:icon.sparkles class="mb-2 size-5 text-violet-600 dark:text-violet-400" />
            <flux:heading size="sm">3. You get a month free</flux:heading>
            <flux:text class="mt-1 text-sm">
                @if ($monthly)
                    {{ $money($monthly) }} off your bill when they make their first payment.
                @else
                    A month off your bill when they make their first payment.
                @endif
            </flux:text>
        </li>
    </ol>

    @if ($shop->billing_exempt)
        <flux:callout icon="information-circle" heading="Your account is already free">
            <flux:callout.text>There's nothing to take off your bill, but the businesses you invite still get the extra {{ $bonusDays }} days.</flux:callout.text>
        </flux:callout>
    @endif

    <section class="space-y-3" x-data="{ link: @js($link), text: @js("I use ".config('app.name')." for {$shop->name}'s bookings and website. Sign up with my link and get {$bonusDays} extra days free: ") }">
        <flux:input :value="$link" readonly copyable label="Your invite link" />

        <div class="flex flex-wrap gap-2">
            <flux:button size="sm" icon="chat-bubble-left-right" x-bind:href="'https://wa.me/?text=' + encodeURIComponent(text + link)" target="_blank" rel="noopener"
                href="https://wa.me/?text={{ rawurlencode($link) }}">WhatsApp</flux:button>
            <flux:button size="sm" icon="envelope"
                href="mailto:?subject={{ rawurlencode('Get '.$bonusDays.' extra days free on '.config('app.name')) }}&body={{ rawurlencode($link) }}"
                x-bind:href="'mailto:?subject=' + encodeURIComponent(@js('Get '.$bonusDays.' extra days free on '.config('app.name'))) + '&body=' + encodeURIComponent(text + link)">Email</flux:button>
            <template x-if="navigator.share">
                <flux:button size="sm" icon="share" x-on:click="navigator.share({ title: @js(config('app.name')), text, url: link }).catch(() => {})">More…</flux:button>
            </template>
        </div>
    </section>

    <section class="space-y-3">
        <div class="flex items-baseline justify-between gap-4">
            <flux:heading size="lg">Businesses you've invited</flux:heading>
            @if ($earned)
                <flux:text class="text-sm">You've earned <strong>{{ $money($earned) }}</strong> in credit</flux:text>
            @endif
        </div>

        @forelse ($referrals as $referral)
            <div class="flex items-center justify-between gap-4 rounded-lg border border-zinc-200 px-4 py-3 dark:border-zinc-700">
                <div class="min-w-0">
                    <div class="truncate font-medium">{{ $referral->referred?->name ?? 'A business' }}</div>
                    <flux:text class="text-sm">Joined {{ $referral->created_at->format('j M Y') }}</flux:text>
                </div>
                @if ($referral->isRewarded())
                    <flux:badge color="green" icon="check" size="sm">{{ $referral->credit_amount ? 'Month free: '.$money($referral->credit_amount) : 'Paying' }}</flux:badge>
                @elseif (in_array($referral->referred?->subscription_status, ['canceled', 'incomplete_expired'], true))
                    <flux:badge color="zinc" size="sm">Didn't continue</flux:badge>
                @else
                    <flux:badge color="amber" size="sm">On their free trial</flux:badge>
                @endif
            </div>
        @empty
            <flux:text>No one yet. Businesses that sign up with your link will show here.</flux:text>
        @endforelse
    </section>
</div>
