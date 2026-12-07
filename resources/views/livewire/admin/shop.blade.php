<?php

use App\Enums\BookingStatus;
use App\Models\Shop;
use App\Services\BillingService;
use App\Support\Money;
use Flux\Flux;
use App\Models\ActivityLog;
use Illuminate\Support\Carbon;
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

    public string $trialUntil = '';

    public int $freeMonths = 1;

    public function mount(Shop $shop): void
    {
        $this->shop = $shop;
    }

    /** Money and suspensions are for owner admins; support admins can look and help. */
    private function ownerOnly(): void
    {
        abort_unless(auth()->user()->isAdminOwner(), 403, 'Only owner admins can do this.');
    }

    public function togglePublished(): void
    {
        $this->shop->forceFill(['is_published' => ! $this->shop->is_published])->save();
        Flux::toast($this->shop->is_published ? 'Website published.' : 'Website unpublished.', variant: 'success');
    }

    public function suspend(): void
    {
        $this->ownerOnly();
        $this->validate();
        $this->shop->forceFill(['suspended_at' => now(), 'suspension_reason' => trim($this->reason) ?: null])->save();
        $this->reason = '';
        Flux::modal('suspend')->close();
        Flux::toast('Shop suspended. Their website is offline.', variant: 'success');
    }

    public function unsuspend(): void
    {
        $this->ownerOnly();
        $this->shop->forceFill(['suspended_at' => null, 'suspension_reason' => null])->save();
        Flux::toast('Suspension lifted.', variant: 'success');
    }

    public function toggleExempt(): void
    {
        $this->ownerOnly();
        $this->shop->forceFill(['billing_exempt' => ! $this->shop->billing_exempt])->save();
        Flux::toast($this->shop->billing_exempt ? 'This shop is now free.' : 'This shop pays again.', variant: 'success');
    }

    /** Text reminders for this shop, while texts are on for chosen shops only. */
    public function toggleTexts(): void
    {
        $this->ownerOnly();
        $this->shop->forceFill(['sms_allowed' => ! $this->shop->sms_allowed])->save();
        Flux::toast($this->shop->sms_allowed ? 'Text reminders turned on for this shop.' : 'Text reminders turned off for this shop.', variant: 'success');
    }

    public function markReviewed(): void
    {
        $this->shop->forceFill(['site_reviewed_at' => now()])->save();
        ActivityLog::record('admin.site_reviewed', 'Reviewed the website', $this->shop);
        Flux::toast('Website marked as reviewed.', variant: 'success');
    }

    public function extendTrial(BillingService $billing): void
    {
        $this->ownerOnly();
        $this->validate(['trialUntil' => ['required', 'date', 'after:today', 'before:'.now()->addYear()->toDateString()]], ['trialUntil.after' => 'Pick a date in the future.']);
        $until = Carbon::parse($this->trialUntil, 'Europe/London')->endOfDay();

        try {
            $billing->extendTrial($this->shop, $until);
        } catch (\Throwable $e) {
            report($e);
            Flux::toast('Stripe said: '.$e->getMessage(), variant: 'danger');

            return;
        }

        $this->shop->refresh();
        ActivityLog::record('admin.trial_extended', 'Extended the trial to '.$until->format('j M Y'), $this->shop);
        Flux::modal('extend-trial')->close();
        Flux::toast('Trial extended to '.$until->format('j F Y').'.', variant: 'success');
    }

    public function giveFreeMonths(BillingService $billing): void
    {
        $this->ownerOnly();
        $this->validate(['freeMonths' => 'required|integer|min:1|max:12']);

        try {
            $billing->giveFreeMonths($this->shop, $this->freeMonths);
        } catch (\Throwable $e) {
            report($e);
            Flux::toast('Stripe said: '.$e->getMessage(), variant: 'danger');

            return;
        }

        $this->shop->refresh();
        ActivityLog::record('admin.free_months', "Gave {$this->freeMonths} free ".str('month')->plural($this->freeMonths), $this->shop);
        Flux::modal('free-months')->close();
        Flux::toast("{$this->freeMonths} free ".str('month')->plural($this->freeMonths).' added. Their next invoices will be £0.', variant: 'success');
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
            'isOwnerAdmin' => auth()->user()->isAdminOwner(),
            'gaps' => $shop->setupGaps(),
            'flags' => $shop->qualityFlags(),
            'timeline' => ActivityLog::with('actor:id,name')->where('shop_id', $shop->id)->latest('id')->take(40)->get(),
            'openReports' => \App\Models\ShopReport::where('shop_id', $shop->id)->where('status', 'open')->count(),
            'siteChangedSinceReview' => ! $shop->site_reviewed_at || \App\Models\SiteVersion::where('shop_id', $shop->id)->where('created_at', '>', $shop->site_reviewed_at)->exists(),
            'reasonLabels' => [
                'too_expensive' => 'Too expensive', 'missing_features' => 'Missing features', 'switched_service' => 'Switched to another service',
                'unused' => "Wasn't using it", 'customer_service' => 'Customer service', 'too_complex' => 'Too complicated', 'low_quality' => 'Quality', 'other' => 'Other',
            ],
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
                {{ $shop->typeName() }}{{ $shop->city ? ' in '.$shop->city : '' }} · joined {{ $shop->created_at->format('j F Y') }}
            </flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button icon="arrow-top-right-on-square" :href="$shop->bookingUrl()" target="_blank">View website</flux:button>
            <flux:button icon="envelope" :href="route('admin.emails', ['shop' => $shop->id])" wire:navigate>Emails</flux:button>
            @if (\App\Support\Impersonation::canImpersonate(auth()->user(), $shop->owner))
                <form method="POST" action="{{ route('admin.impersonate', $shop->owner) }}">
                    @csrf
                    <flux:button type="submit" icon="user-circle">Log in as owner</flux:button>
                </form>
            @endif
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

    @if ($openReports)
        <flux:callout icon="flag" variant="warning" heading="{{ $openReports }} open {{ Str::plural('report', $openReports) }} about this shop">
            <flux:callout.text><flux:link :href="route('admin.review')" wire:navigate>Review reports</flux:link></flux:callout.text>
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
                    'Card payments' => $shop->stripe_account_id && $shop->stripe_charges_enabled ? 'Stripe connected: deposits go to them' : ($shop->deposit_type !== \App\Enums\DepositType::None ? 'Not connected: no deposits taken until they connect' : ($shop->stripe_account_id ? 'Stripe set-up unfinished' : 'Not connected')),
                    'Deposits' => $shop->deposit_type->label(),
                ] as $label => $value)
                    <div class="flex justify-between gap-4">
                        <dt class="text-zinc-500">{{ $label }}</dt>
                        <dd class="text-right break-all">{{ $value ?: '—' }}</dd>
                    </div>
                @endforeach
            </dl>
            @if ($gaps || $flags)
                <div class="mt-4 space-y-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                    @foreach ($gaps as $gap)
                        <div class="flex items-center gap-2 text-sm"><flux:icon name="exclamation-circle" variant="mini" class="text-amber-500" /> {{ $gap }}</div>
                    @endforeach
                    @if ($flags)
                        <div class="flex flex-wrap gap-1 pt-1">
                            @foreach ($flags as $flag)
                                <flux:badge size="sm" color="amber">{{ $flag }}</flux:badge>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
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
                    'Invited by' => $shop->referredBy?->referrer?->name,
                    'Businesses invited' => ($invited = $shop->referrals()->count()) ? $invited.' ('.$shop->referrals()->where('status', 'rewarded')->count().' paying)' : null,
                ] as $label => $value)
                    <div class="flex justify-between gap-4">
                        <dt class="text-zinc-500">{{ $label }}</dt>
                        <dd class="text-right">{{ filled($value) ? $value : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
            @if ($shop->canceled_at)
                <div class="mt-4 rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-700/40">
                    <span class="font-medium">{{ $shop->subscription_status === 'canceled' ? 'Cancelled' : 'Cancelling at the end of the period' }}</span>
                    ({{ $shop->canceled_at->format('j M Y') }}).
                    {{ $shop->cancel_reason ? 'Reason: '.($reasonLabels[$shop->cancel_reason] ?? $shop->cancel_reason).'.' : 'No reason given.' }}
                    @if ($shop->cancel_comment)
                        <span class="mt-1 block italic">“{{ $shop->cancel_comment }}”</span>
                    @endif
                </div>
            @endif
            @if ($isOwnerAdmin && $billingOn && $shop->subscription_id && in_array($shop->subscription_status, ['trialing', 'active', 'past_due']))
                <div class="mt-4 flex flex-wrap gap-2">
                    @if ($shop->subscription_status === 'trialing')
                        <flux:modal.trigger name="extend-trial">
                            <flux:button size="sm" icon="calendar">Extend trial</flux:button>
                        </flux:modal.trigger>
                    @endif
                    <flux:modal.trigger name="free-months">
                        <flux:button size="sm" icon="gift">Give free months</flux:button>
                    </flux:modal.trigger>
                </div>
            @endif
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
                    <flux:heading>Website review</flux:heading>
                    <flux:text class="text-sm">
                        {{ $shop->site_reviewed_at ? 'Last reviewed '.$shop->site_reviewed_at->format('j M Y').($siteChangedSinceReview ? ', and published again since.' : '.') : 'Never reviewed.' }}
                    </flux:text>
                </div>
                @if ($siteChangedSinceReview)
                    <flux:button wire:click="markReviewed" icon="check">Mark reviewed</flux:button>
                @endif
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4 py-3">
                <div>
                    <flux:heading>Free account</flux:heading>
                    <flux:text class="text-sm">{{ $shop->billing_exempt ? 'Never asked to pay. Good for friends, partners and testing.' : 'Pays the normal subscription.' }}</flux:text>
                </div>
                @if ($isOwnerAdmin)
                    <flux:button wire:click="toggleExempt">{{ $shop->billing_exempt ? 'Make them pay' : 'Make free' }}</flux:button>
                @endif
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4 py-3">
                @php($textMode = \App\Support\TextMessages::mode())
                <div>
                    <flux:heading>Text reminders</flux:heading>
                    <flux:text class="text-sm">
                        @if ($textMode === 'off')
                            Off for every shop. Turn them on in <flux:link :href="route('admin.settings')" wire:navigate>Settings</flux:link>.
                        @else
                            {{ \App\Support\TextMessages::availableTo($shop) ? ($shop->sms_reminders ? 'On' : 'Allowed, but the owner has switched them off') : ($textMode === 'chosen' && ! $shop->sms_allowed ? 'Not turned on for this shop' : 'Off: Twilio isn\'t set up') }}.
                            {{ \App\Support\TextMessages::usedThisMonth($shop) }} of {{ \App\Support\TextMessages::allowance() }} used this month.
                            <flux:link :href="route('admin.texts', ['shop' => $shop->id])" wire:navigate>See texts</flux:link>
                        @endif
                    </flux:text>
                </div>
                @if ($textMode === 'chosen' && $isOwnerAdmin)
                    <flux:button wire:click="toggleTexts">{{ $shop->sms_allowed ? 'Turn off' : 'Turn on' }}</flux:button>
                @elseif ($textMode === 'all')
                    <flux:text class="text-xs">On for all shops</flux:text>
                @endif
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4 py-3">
                <div>
                    <flux:heading>Suspend</flux:heading>
                    <flux:text class="text-sm">Takes the website offline and locks the dashboard, whatever they've paid. Nothing is deleted.</flux:text>
                </div>
                @if (! $isOwnerAdmin)
                    <flux:text class="text-xs">Owner admins only</flux:text>
                @elseif ($shop->suspended_at)
                    <flux:button wire:click="unsuspend">Lift suspension</flux:button>
                @else
                    <flux:modal.trigger name="suspend">
                        <flux:button variant="danger">Suspend</flux:button>
                    </flux:modal.trigger>
                @endif
            </div>
        </div>
    </section>

    <div class="grid gap-8 lg:grid-cols-[3fr_2fr]">
        {{-- Timeline --}}
        <section class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <div class="flex items-center justify-between gap-2">
                <flux:heading size="lg">Timeline</flux:heading>
                <flux:link :href="route('admin.activity', ['scope' => 'all', 'search' => $shop->name])" wire:navigate class="text-sm">All activity</flux:link>
            </div>
            <ol class="mt-4 space-y-3 border-l border-zinc-200 pl-4 dark:border-zinc-700">
                @forelse ($timeline as $entry)
                    <li class="relative text-sm" wire:key="t-{{ $entry->id }}">
                        <span class="absolute -left-[21px] top-1.5 size-2.5 rounded-full {{ $entry->by_admin ? 'bg-red-400' : (str_starts_with($entry->event, 'billing.') ? 'bg-[#7c5a8a]' : 'bg-zinc-300 dark:bg-zinc-500') }}"></span>
                        <span>{{ $entry->description }}</span>
                        <span class="block text-xs text-zinc-500">{{ $entry->created_at->format('j M Y, H:i') }} · {{ $entry->actorLabel() }}</span>
                    </li>
                @empty
                    <li class="text-sm text-zinc-500">Nothing recorded yet. Events are recorded from now on.</li>
                @endforelse
            </ol>
        </section>

        <livewire:admin.notes :shop-id="$shop->id" :key="'notes-shop-'.$shop->id" />
    </div>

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

    <flux:modal name="extend-trial" class="w-full max-w-md">
        <form wire:submit="extendTrial" class="space-y-6">
            <div>
                <flux:heading size="lg">Extend their trial</flux:heading>
                <flux:text class="mt-2">Currently ends {{ $shop->trial_ends_at?->format('j F Y') ?? '—' }}. Their first payment moves to the new date.</flux:text>
            </div>
            <flux:input wire:model="trialUntil" type="date" label="New end date" :min="now()->addDay()->toDateString()" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Extend trial</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="free-months" class="w-full max-w-md">
        <form wire:submit="giveFreeMonths" class="space-y-6">
            <div>
                <flux:heading size="lg">Give free months</flux:heading>
                <flux:text class="mt-2">Adds a 100% off discount to their subscription in Stripe for this many monthly payments{{ $shop->subscription_status === 'trialing' ? ', starting after their trial' : '' }}. It replaces any discount they already have.</flux:text>
            </div>
            <flux:select wire:model="freeMonths" label="How many months">
                @foreach ([1, 2, 3, 6, 12] as $n)
                    <flux:select.option :value="$n">{{ $n }} {{ Str::plural('month', $n) }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Give free months</flux:button>
            </div>
        </form>
    </flux:modal>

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
