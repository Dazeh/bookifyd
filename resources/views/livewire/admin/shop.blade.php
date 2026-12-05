<?php

use App\Enums\BookingStatus;
use App\Models\Shop;
use App\Services\BillingService;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Shop')] class extends Component {
    #[Locked]
    public Shop $shop;

    #[Validate('nullable|string|max:500')]
    public string $reason = '';

    public function mount(Shop $shop): void
    {
        $this->shop = $shop;
    }

    /** Every admin change is written to the log: who did what to which shop. */
    private function audit(string $action, array $context = []): void
    {
        Log::info("Admin: $action", ['admin_id' => auth()->id(), 'shop_id' => $this->shop->id] + $context);
    }

    public function togglePublished(): void
    {
        $this->shop->forceFill(['is_published' => ! $this->shop->is_published])->save();
        $this->audit($this->shop->is_published ? 'published shop' : 'unpublished shop');
        Flux::toast($this->shop->is_published ? 'Website published.' : 'Website unpublished.', variant: 'success');
    }

    public function suspend(): void
    {
        $this->validate();
        $this->shop->forceFill(['suspended_at' => now(), 'suspension_reason' => trim($this->reason) ?: null])->save();
        $this->audit('suspended shop', ['reason' => $this->shop->suspension_reason]);
        $this->reason = '';
        Flux::modal('suspend')->close();
        Flux::toast('Shop suspended. Their website is offline.', variant: 'success');
    }

    public function unsuspend(): void
    {
        $this->shop->forceFill(['suspended_at' => null, 'suspension_reason' => null])->save();
        $this->audit('unsuspended shop');
        Flux::toast('Suspension lifted.', variant: 'success');
    }

    public function toggleExempt(): void
    {
        $this->shop->forceFill(['billing_exempt' => ! $this->shop->billing_exempt])->save();
        $this->audit($this->shop->billing_exempt ? 'made shop free' : 'removed free account');
        Flux::toast($this->shop->billing_exempt ? 'This shop is now free.' : 'This shop pays again.', variant: 'success');
    }

    public function refreshBilling(BillingService $billing): void
    {
        if (! $this->shop->subscription_id) {
            return;
        }

        try {
            $billing->syncSubscription($this->shop->subscription_id);
            $this->shop->refresh();
            Flux::toast('Refreshed from Stripe.', variant: 'success');
        } catch (\Throwable $e) {
            report($e);
            Flux::toast('Stripe said: '.$e->getMessage(), variant: 'danger');
        }
    }

    public function with(BillingService $billing): array
    {
        $shop = $this->shop;
        $prices = rescue(fn () => $billing->pricesFor($shop), report: true);
        $stripe = 'https://dashboard.stripe.com/'.(str_starts_with((string) config('services.stripe.secret'), 'sk_live') ? '' : 'test/');

        return [
            'billingOn' => $billing->enabled(),
            'monthly' => $prices ? Money::format($prices['base'] + $billing->extraBarbers($shop) * $prices['extra'], $prices['currency']) : null,
            'stripe' => $stripe,
            'team' => $shop->staff()->with('user')->get(),
            'stats' => [
                'Bookings in the last 30 days' => $shop->bookings()->where('created_at', '>=', now()->subDays(30))->count(),
                'Upcoming bookings' => $shop->bookings()->where('starts_at', '>=', now())->whereIn('status', [BookingStatus::Confirmed, BookingStatus::PendingPayment])->count(),
                'All-time bookings' => $shop->bookings()->count(),
                'Clients' => $shop->customers()->count(),
                'Services' => $shop->services()->count(),
            ],
        ];
    }
}; ?>

<div class="space-y-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:link :href="route('admin.shops')" wire:navigate class="text-sm">← All shops</flux:link>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <flux:heading size="xl">{{ $shop->name }}</flux:heading>
                <x-admin.state-badge :shop="$shop" />
                @unless ($shop->is_published)
                    <flux:badge size="sm" color="zinc">Unpublished</flux:badge>
                @endunless
            </div>
            <flux:subheading>
                {{ \App\Models\Shop::BUSINESS_TYPES[$shop->business_type] ?? 'Business' }}{{ $shop->city ? ' in '.$shop->city : '' }} · joined {{ $shop->created_at->format('j F Y') }}
            </flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button icon="arrow-top-right-on-square" :href="$shop->bookingUrl()" target="_blank">View website</flux:button>
            <form method="POST" action="{{ route('shop.switch', $shop->id) }}">
                @csrf
                <flux:button type="submit" variant="primary" icon="arrow-right-end-on-rectangle">Open their dashboard</flux:button>
            </form>
        </div>
    </div>

    @if ($shop->suspended_at)
        <flux:callout icon="pause-circle" variant="danger" heading="Suspended {{ $shop->suspended_at->format('j F Y, H:i') }}">
            <flux:callout.text>
                {{ $shop->suspension_reason ?: 'No reason given.' }}
                Their website is offline and their team can only see a "paused" message.
                @if (in_array($shop->subscription_status, ['trialing', 'active', 'past_due']))
                    Their Stripe subscription is still running, so they're still being charged: pause or cancel it in Stripe if they shouldn't be.
                @endif
            </flux:callout.text>
        </flux:callout>
    @elseif ($shop->billing_exempt && in_array($shop->subscription_status, ['trialing', 'active', 'past_due']))
        <flux:callout icon="exclamation-triangle" variant="warning" heading="Free account with a live Stripe subscription">
            <flux:callout.text>They'll keep being charged until you cancel the subscription in Stripe.</flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid gap-4 sm:grid-cols-3 lg:grid-cols-5">
        @foreach ($stats as $label => $value)
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text class="text-xs">{{ $label }}</flux:text>
                <div class="mt-1 text-xl font-semibold tabular-nums">{{ number_format($value) }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid gap-8 lg:grid-cols-2">
        {{-- Details --}}
        <section class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">Details</flux:heading>
            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-zinc-500">Owner</dt>
                    <dd class="text-right"><flux:link :href="route('admin.users.show', $shop->owner)" wire:navigate>{{ $shop->owner->name }}</flux:link> ({{ $shop->owner->email }})</dd>
                </div>
                @foreach ([
                    'Web address' => $shop->bookingUrl(),
                    'Phone' => $shop->phone,
                    'Email' => $shop->email,
                    'Address' => $shop->fullAddress(),
                    'Card payments' => $shop->stripe_account_id ? ($shop->stripe_charges_enabled ? 'Stripe connected' : 'Stripe set-up unfinished') : 'Not connected',
                ] as $label => $value)
                    <div class="flex justify-between gap-4">
                        <dt class="text-zinc-500">{{ $label }}</dt>
                        <dd class="text-right break-all">{{ $value ?: '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        {{-- Billing --}}
        <section class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <div class="flex items-center justify-between gap-2">
                <flux:heading size="lg">Subscription</flux:heading>
                @if ($shop->subscription_id && $billingOn)
                    <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="refreshBilling">Refresh from Stripe</flux:button>
                @endif
            </div>
            <dl class="mt-4 space-y-2 text-sm">
                @foreach ([
                    'Stripe status' => $shop->subscription_status,
                    'Trial ends' => $shop->trial_ends_at?->format('j M Y'),
                    'Next payment' => $shop->subscription_renews_at?->format('j M Y'),
                    'Payment failed' => $shop->payment_failed_at?->format('j M Y').($shop->payment_failed_at ? ' (grace ends '.$shop->graceEndsAt()->format('j M').')' : ''),
                    'Extra team members billed' => $shop->subscription_id ? $shop->billed_extra_barbers : null,
                    'Monthly price' => $monthly,
                ] as $label => $value)
                    <div class="flex justify-between gap-4">
                        <dt class="text-zinc-500">{{ $label }}</dt>
                        <dd class="text-right">{{ filled($value) ? $value : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
            @if ($shop->billing_customer_id)
                <div class="mt-4 flex flex-wrap gap-3 text-sm">
                    <flux:link :href="$stripe.'customers/'.$shop->billing_customer_id" target="_blank">Customer in Stripe ↗</flux:link>
                    @if ($shop->subscription_id)
                        <flux:link :href="$stripe.'subscriptions/'.$shop->subscription_id" target="_blank">Subscription in Stripe ↗</flux:link>
                    @endif
                </div>
            @endif
        </section>
    </div>

    {{-- Controls --}}
    <section class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <flux:heading size="lg">Controls</flux:heading>
        <div class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-700">
            <div class="flex flex-wrap items-center justify-between gap-4 py-3">
                <div>
                    <flux:heading>Website</flux:heading>
                    <flux:text class="text-sm">{{ $shop->is_published ? 'Published: anyone can find and book them.' : 'Unpublished: only their team can see it.' }}</flux:text>
                </div>
                <flux:button wire:click="togglePublished">{{ $shop->is_published ? 'Unpublish' : 'Publish' }}</flux:button>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4 py-3">
                <div>
                    <flux:heading>Free account</flux:heading>
                    <flux:text class="text-sm">{{ $shop->billing_exempt ? 'Never asked to pay. Good for friends, partners and testing.' : 'Pays the normal subscription.' }}</flux:text>
                </div>
                <flux:button wire:click="toggleExempt">{{ $shop->billing_exempt ? 'Make them pay' : 'Make free' }}</flux:button>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4 py-3">
                <div>
                    <flux:heading>Suspend</flux:heading>
                    <flux:text class="text-sm">Takes the website offline and locks the dashboard, whatever they've paid. Nothing is deleted.</flux:text>
                </div>
                @if ($shop->suspended_at)
                    <flux:button wire:click="unsuspend">Lift suspension</flux:button>
                @else
                    <flux:modal.trigger name="suspend">
                        <flux:button variant="danger">Suspend</flux:button>
                    </flux:modal.trigger>
                @endif
            </div>
        </div>
    </section>

    {{-- Team --}}
    <section>
        <flux:heading size="lg">Team</flux:heading>
        <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @forelse ($team as $member)
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm" wire:key="staff-{{ $member->id }}">
                    <span>
                        <span class="font-medium">{{ $member->name }}</span>
                        @if ($member->user)
                            <flux:link class="block text-xs" :href="route('admin.users.show', $member->user)" wire:navigate>{{ $member->user->email }}</flux:link>
                        @else
                            <span class="block text-xs text-zinc-500">No login</span>
                        @endif
                    </span>
                    <span class="flex flex-wrap gap-1">
                        <flux:badge size="sm">{{ $member->isManager() ? 'Manager' : 'Staff' }}</flux:badge>
                        @if (! $member->is_active)
                            <flux:badge size="sm" color="zinc">Inactive</flux:badge>
                        @elseif ($member->is_bookable)
                            <flux:badge size="sm" color="green">Bookable</flux:badge>
                        @endif
                    </span>
                </div>
            @empty
                <div class="px-4 py-8 text-center text-sm text-zinc-500">No team members.</div>
            @endforelse
        </div>
    </section>

    <flux:modal name="suspend" class="w-full max-w-md">
        <form wire:submit="suspend" class="space-y-6">
            <div>
                <flux:heading size="lg">Suspend {{ $shop->name }}?</flux:heading>
                <flux:text class="mt-2">Their website goes offline straight away and their team is locked out of the dashboard until you lift it.</flux:text>
            </div>
            <flux:textarea wire:model="reason" label="Reason (shown to the shop)" rows="3" placeholder="e.g. We've had complaints about no-shows. Please contact support." />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Suspend shop</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
