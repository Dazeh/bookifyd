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
use Livewire\WithFileUploads;

new #[Layout('components.layouts.admin'), Title('Shop')] class extends Component {
    use WithFileUploads;

    #[Locked]
    public Shop $shop;

    // "Website design": copy it to another shop, or bring one in from an exported file.
    public string $copyTo = '';

    public $importFile = null;

    #[Validate('nullable|string|max:500')]
    public string $reason = '';

    public string $trialUntil = '';

    /** "Delete demo shop": its name, typed to confirm. */
    public string $confirmName = '';

    // "Give a discount"
    public string $discountType = 'percent';
    public string $discountValue = '';
    public string $discountMonths = '3';

    // "Change owner"
    public string $newOwnerEmail = '';
    public string $newOwnerName = '';
    public bool $newOwnerWelcome = true;
    public bool $passTeamPlace = true;

    // "Message": start a conversation with the shop (it lands in their Help & support).
    public string $chatSubject = '';
    public string $chatBody = '';

    public function mount(Shop $shop): void
    {
        $this->shop = $shop;
    }

    /** Money and suspensions are for owner admins; support admins can look and help. */
    private function ownerOnly(): void
    {
        abort_unless(auth()->user()->isAdminOwner(), 403, 'Only owner admins can do this.');
    }

    public function startChat(): void
    {
        $this->validate([
            'chatSubject' => ['required', 'string', 'max:150'],
            'chatBody' => ['required', 'string', 'max:10000'],
        ], [], ['chatSubject' => 'subject', 'chatBody' => 'message']);

        $ticket = \App\Models\SupportTicket::startWithShop(auth()->user(), $this->shop, trim($this->chatSubject), trim($this->chatBody));
        ActivityLog::record('ticket.started', 'Started '.$ticket->label().' with '.$this->shop->name.': '.$ticket->subject, $this->shop, $this->shop->owner);

        $this->redirectRoute('admin.tickets.show', $ticket, navigate: true);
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

    /** A demo: kept out of search and listings (shown by link only) and free. */
    public function toggleDemo(): void
    {
        $this->ownerOnly();
        $demo = ! $this->shop->is_demo;
        $this->shop->forceFill(['is_demo' => $demo] + ($demo ? ['billing_exempt' => true] : []))->save();
        Flux::toast($demo ? 'Now a demo: hidden from search, and free.' : 'No longer a demo: it shows in search once published.', variant: 'success');
    }

    /** Demo shops only: a year of made-up bookings, clients and reviews (replacing any from before). */
    public function fillDemo(\App\Services\DemoData $demo): void
    {
        $this->ownerOnly();
        abort_unless($this->shop->is_demo, 403);

        if (! $demo->canFill($this->shop)) {
            Flux::toast('Add a service and a team member who does it first.', variant: 'danger');

            return;
        }

        $made = $demo->fill($this->shop);
        Flux::toast("Added {$made['bookings']} bookings, {$made['clients']} clients and {$made['reviews']} reviews.", variant: 'success');
    }

    /** Demo shops only, for owner admins: gone for good, with its made-up data and photos. */
    public function deleteDemo(): void
    {
        $this->ownerOnly();
        abort_unless($this->shop->is_demo, 403);

        if (trim($this->confirmName) !== $this->shop->name) {
            $this->addError('confirmName', 'Type the name exactly as shown to confirm.');

            return;
        }

        $name = $this->shop->name;
        \App\Support\DeleteDemoShop::run($this->shop);
        ActivityLog::record('admin.shop_deleted', "Deleted the demo shop {$name}");

        session()->flash('status', "{$name} has been deleted.");
        $this->redirectRoute('admin.shops', navigate: true);
    }

    /** The website design as a .zip, to import into another shop (here or on another copy of the site). */
    public function exportDesign()
    {
        $path = \App\Support\SiteTransfer::export($this->shop);
        ActivityLog::record('admin.site_exported', 'Exported the website design', $this->shop);

        return response()->download($path, \Illuminate\Support\Str::slug($this->shop->name).'-website.zip')->deleteFileAfterSend();
    }

    /** Put this shop's design into another shop's draft. Their live site doesn't change until they publish. */
    public function copyDesign(): void
    {
        $this->ownerOnly();
        $this->validate(['copyTo' => ['required', 'integer', 'exists:shops,id', 'not_in:'.$this->shop->id]], ['copyTo.required' => 'Choose a shop to copy it to.']);

        $to = Shop::findOrFail($this->copyTo);
        \App\Support\SiteTransfer::copy($this->shop, $to);
        ActivityLog::record('admin.site_copied', "Copied the website design from {$this->shop->name}", $to);

        $this->reset('copyTo');
        Flux::modal('copy-design')->close();
        Flux::toast(heading: 'Design copied', text: "It's in {$to->name}'s website builder as unpublished changes. Publish it there when it looks right.", variant: 'success');
    }

    /** Bring in a design exported from another shop, as this shop's unpublished changes. */
    public function importDesign(): void
    {
        $this->ownerOnly();
        $this->validate(['importFile' => ['required', 'file', 'max:12288']], ['importFile.required' => 'Choose a design file (.zip) to import.', 'importFile.max' => 'That file is over 12 MB.']);

        \App\Support\SiteTransfer::import($this->importFile->getRealPath(), $this->shop);
        ActivityLog::record('admin.site_imported', 'Imported a website design from a file', $this->shop);

        $this->reset('importFile');
        Flux::modal('import-design')->close();
        Flux::toast(heading: 'Design imported', text: 'It\'s in the website builder as unpublished changes. Publish it there when it looks right.', variant: 'success');
    }

    public function clearDemo(\App\Services\DemoData $demo): void
    {
        $this->ownerOnly();
        $demo->clear($this->shop);
        Flux::toast('Demo bookings, clients and reviews removed.', variant: 'success');
    }

    /**
     * Hand the shop to someone else: an existing account, or a new one made here. Handy for a demo
     * built under an admin's account that becomes a client's real shop.
     */
    public function changeOwner(): void
    {
        $this->ownerOnly();
        $this->validate(['newOwnerEmail' => ['required', 'email', 'max:255']], [], ['newOwnerEmail' => 'email']);

        $email = \Illuminate\Support\Str::lower(trim($this->newOwnerEmail));
        $old = $this->shop->owner;
        if ($email === \Illuminate\Support\Str::lower($old->email)) {
            $this->addError('newOwnerEmail', 'They already own it.');

            return;
        }

        $existing = \App\Models\User::where('email', $email)->first();
        if (! $existing) {
            $this->validate(['newOwnerName' => ['required', 'string', 'max:255']], ['newOwnerName.required' => "There's no account with that email yet. Add their name to make one."]);
        }

        $new = \Illuminate\Support\Facades\DB::transaction(function () use ($existing, $email, $old) {
            $new = $existing ?? \App\Support\AdminAccounts::create($this->newOwnerName, $email, welcome: false);

            // The old owner's place in the team (their bookings, hours and services) becomes the new owner's.
            $oldStaff = $this->shop->staff()->where('user_id', $old->id)->first();
            if ($this->passTeamPlace && $oldStaff && ! $this->shop->staff()->where('user_id', $new->id)->exists()) {
                $oldStaff->forceFill(['name' => $new->name, 'email' => $new->email, 'user_id' => $new->id])->save();
            }

            $this->shop->forceFill([
                'owner_id' => $new->id,
                'email' => $this->shop->email === $old->email ? $new->email : $this->shop->email,
            ])->save();

            return $new;
        });

        if (! $existing && $this->newOwnerWelcome) {
            \App\Support\AdminAccounts::sendWelcome($new, $this->shop->name);
        }

        ActivityLog::record('admin.owner_changed', "Changed the owner from {$old->name} to {$new->name}", $this->shop);
        $this->shop->refresh();
        $this->reset('newOwnerEmail', 'newOwnerName', 'newOwnerWelcome', 'passTeamPlace');
        Flux::modal('change-owner')->close();
        Flux::toast("{$new->name} now owns {$this->shop->name}.".(! $existing && $this->newOwnerWelcome ? ' They have been emailed a link to choose a password.' : ''), variant: 'success');
    }

    /** Text reminders for this shop, while texts are on for chosen shops only. */
    public function toggleTexts(): void
    {
        $this->ownerOnly();
        $this->shop->forceFill(['sms_allowed' => ! $this->shop->sms_allowed])->save();
        Flux::toast($this->shop->sms_allowed ? 'Text reminders turned on for this shop.' : 'Text reminders turned off for this shop.', variant: 'success');
    }

    /** Connecting Instagram for this shop, while it's on for chosen shops only. */
    public function toggleInstagram(): void
    {
        $this->ownerOnly();
        $this->shop->forceFill(['instagram_allowed' => ! $this->shop->instagram_allowed])->save();
        Flux::toast($this->shop->instagram_allowed ? 'This shop can now connect Instagram.' : 'Instagram turned off for this shop.', variant: 'success');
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

    public function giveDiscount(BillingService $billing): void
    {
        $this->ownerOnly();
        $this->validate([
            'discountType' => 'required|in:percent,amount',
            'discountValue' => $this->discountType === 'percent' ? 'required|integer|min:1|max:100' : 'required|numeric|min:0.01|max:10000|decimal:0,2',
            'discountMonths' => 'required|in:forever,1,2,3,6,12',
        ], attributes: ['discountValue' => $this->discountType === 'percent' ? 'percentage' : 'amount']);

        $months = $this->discountMonths === 'forever' ? null : (int) $this->discountMonths;
        $percent = $this->discountType === 'percent' ? (int) $this->discountValue : null;
        $amount = $this->discountType === 'amount' ? (int) round((float) $this->discountValue * 100) : null;

        try {
            $billing->giveDiscount($this->shop, $percent, $amount, $months);
        } catch (\Throwable $e) {
            report($e);
            Flux::toast('Stripe said: '.$e->getMessage(), variant: 'danger');

            return;
        }

        $this->shop->refresh();
        $label = $this->shop->discount_label ?? 'A discount';
        ActivityLog::record('admin.discount', 'Gave a discount: '.$label, $this->shop);
        Flux::modal('give-discount')->close();
        $this->reset('discountValue');
        Flux::toast("Discount added: $label.", variant: 'success');
    }

    public function removeDiscount(BillingService $billing): void
    {
        $this->ownerOnly();

        try {
            $billing->removeDiscount($this->shop);
        } catch (\Throwable $e) {
            report($e);
            Flux::toast('Stripe said: '.$e->getMessage(), variant: 'danger');

            return;
        }

        $this->shop->refresh();
        ActivityLog::record('admin.discount_removed', 'Removed their discount', $this->shop);
        Flux::toast('Discount removed. They pay the full price from their next payment.', variant: 'success');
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
            'currencySymbol' => ['gbp' => '£', 'eur' => '€', 'usd' => '$'][$prices['currency'] ?? 'gbp'] ?? strtoupper($prices['currency']),
            'team' => $shop->staff()->with('user')->get(),
            'people' => \App\Support\Presence::shopPeople($shop),
            'isOwnerAdmin' => auth()->user()->isAdminOwner(),
            'otherShops' => auth()->user()->isAdminOwner() ? Shop::whereKeyNot($shop->id)->orderBy('name')->get(['id', 'name', 'is_demo']) : collect(),
            'hasDemoData' => app(\App\Services\DemoData::class)->hasDemoData($shop),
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
                <x-presence :at="$people->max('last_seen_at')" />
            </div>
            <flux:subheading>
                {{ $shop->typeName() }}{{ $shop->city ? ' in '.$shop->city : '' }} · joined {{ $shop->created_at->format('j F Y') }}
            </flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:modal.trigger name="start-chat">
                <flux:button icon="chat-bubble-left-right">Message</flux:button>
            </flux:modal.trigger>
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
                    <dd class="text-right">
                        <flux:link :href="route('admin.users.show', $shop->owner)" wire:navigate>{{ $shop->owner->name }}</flux:link> ({{ $shop->owner->email }})
                        @if ($isOwnerAdmin)
                            <flux:modal.trigger name="change-owner">
                                <button type="button" class="ms-1 text-xs text-zinc-500 underline hover:text-zinc-800 dark:hover:text-zinc-200">Change</button>
                            </flux:modal.trigger>
                        @endif
                    </dd>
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
                    'Discount' => $shop->discount_label ? $shop->discount_label.($shop->discount_ends_at ? ' (ends '.$shop->discount_ends_at->format('j M Y').')' : '') : null,
                    'Sign-up code' => ($offerLabel = \App\Services\BillingService::shopOfferLabel($shop))
                        ? ($shop->signupCode ? $shop->signupCode->code.': ' : '').$offerLabel.($shop->signup_offer_applied_at ? ' (added '.$shop->signup_offer_applied_at->format('j M Y').')' : ' (added when the trial ends)')
                        : null,
                    'Invited by' => $shop->referredBy?->referrer?->name,
                    'Came from' => $shop->campaignPage ? $shop->campaignPage->area.' campaign page' : null,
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
                    <flux:modal.trigger name="give-discount">
                        <flux:button size="sm" icon="gift">{{ $shop->discount_label ? 'Change discount' : 'Give a discount' }}</flux:button>
                    </flux:modal.trigger>
                    @if ($shop->discount_label)
                        <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeDiscount" wire:confirm="Remove their discount ({{ $shop->discount_label }})? They'll pay the full price from their next payment.">Remove discount</flux:button>
                    @endif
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
                    <flux:heading>Website design</flux:heading>
                    <flux:text class="text-sm">Move this shop's look, sections, text and website photos to another shop, as unpublished changes there. Its reviews, figures, map pin and search text stay behind.</flux:text>
                </div>
                <div class="flex flex-wrap gap-2">
                    <flux:button icon="arrow-down-tray" wire:click="exportDesign">Export</flux:button>
                    @if ($isOwnerAdmin)
                        <flux:modal.trigger name="copy-design">
                            <flux:button icon="document-duplicate">Copy to…</flux:button>
                        </flux:modal.trigger>
                        <flux:modal.trigger name="import-design">
                            <flux:button icon="arrow-up-tray">Import…</flux:button>
                        </flux:modal.trigger>
                    @endif
                </div>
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
                <div>
                    <flux:heading>Demo shop</flux:heading>
                    <flux:text class="text-sm">{{ $shop->is_demo ? 'Hidden from search, the homepage and search engines. Anyone with the link can still see it and book.' : 'A real business: listed once published.' }}</flux:text>
                </div>
                @if ($isOwnerAdmin)
                    <flux:button wire:click="toggleDemo">{{ $shop->is_demo ? 'Make it real' : 'Make a demo' }}</flux:button>
                @endif
            </div>

            @if ($shop->is_demo || $hasDemoData)
                <div class="flex flex-wrap items-center justify-between gap-4 py-3">
                    <div>
                        <flux:heading>Demo data</flux:heading>
                        <flux:text class="text-sm">
                            {{ $hasDemoData ? 'Has made-up clients, bookings and reviews.' : 'No made-up bookings yet.' }}
                            A year of bookings and three weeks ahead, with clients and reviews, for the calendar, Insights and website. Made-up clients are never emailed or texted.
                        </flux:text>
                    </div>
                    @if ($isOwnerAdmin)
                        <div class="flex gap-2">
                            @if ($shop->is_demo)
                                <flux:button wire:click="fillDemo" wire:confirm="{{ $hasDemoData ? 'Replace the demo data with new?' : 'Fill this shop with demo data?' }}">{{ $hasDemoData ? 'Refresh' : 'Fill with demo data' }}</flux:button>
                            @endif
                            @if ($hasDemoData)
                                <flux:button variant="ghost" wire:click="clearDemo" wire:confirm="Remove all made-up clients, bookings and reviews?">Remove</flux:button>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

            @if ($shop->is_demo && $isOwnerAdmin)
                <div class="flex flex-wrap items-center justify-between gap-4 py-3">
                    <div>
                        <flux:heading>Delete this demo shop</flux:heading>
                        <flux:text class="text-sm">Removes it for good: its website, services, team, bookings, clients, reviews and photos. Team members' logins stay.</flux:text>
                    </div>
                    <flux:modal.trigger name="delete-demo">
                        <flux:button variant="danger" icon="trash">Delete</flux:button>
                    </flux:modal.trigger>
                </div>
            @endif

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
                @php($igMode = \App\Services\Instagram::mode())
                @php($igAccount = $shop->instagramAccount)
                <div>
                    <flux:heading>Instagram reels</flux:heading>
                    <flux:text class="text-sm">
                        @if (! \App\Services\Instagram::configured())
                            Off: the INSTAGRAM_* settings aren't on the server yet.
                        @else
                            {{ \App\Services\Instagram::availableTo($shop) ? 'They can connect their Instagram in the website builder' : 'Not turned on for this shop' }}.
                            {{ $igAccount ? 'Connected: @'.$igAccount->username.'.' : '' }}
                            @if ($igMode === 'chosen' && ! $shop->instagram_allowed)
                                Until Meta approves the app, they also need a role on it (Meta app → App roles).
                            @endif
                        @endif
                    </flux:text>
                </div>
                @if ($igMode === 'chosen' && $isOwnerAdmin)
                    <flux:button wire:click="toggleInstagram">{{ $shop->instagram_allowed ? 'Turn off' : 'Turn on' }}</flux:button>
                @else
                    <flux:text class="text-xs">{{ $igMode === 'all' ? 'On for all shops' : '' }}</flux:text>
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

    <flux:modal name="start-chat" class="w-full max-w-lg">
        <form wire:submit="startChat" class="space-y-5">
            <div>
                <flux:heading size="lg">Message {{ $shop->name }}</flux:heading>
                <flux:text class="mt-1">It opens a conversation in their Help &amp; support, and you carry on from the ticket.</flux:text>
            </div>
            <div class="space-y-2 rounded-lg bg-zinc-50 p-3 dark:bg-zinc-800/60">
                @foreach ($people as $person)
                    <div class="flex items-center justify-between gap-3 text-sm">
                        <span class="truncate">{{ $person->name }}{{ $person->id === $shop->owner_id ? ' (owner)' : '' }}</span>
                        <x-presence :at="$person->last_seen_at" />
                    </div>
                @endforeach
            </div>
            <flux:input wire:model="chatSubject" label="Subject" maxlength="150" />
            <flux:textarea wire:model="chatBody" label="Message" rows="5" />
            <flux:text class="text-xs">{{ $shop->owner->isOnline() ? 'The owner is online, so they\'ll see it pop up straight away.' : 'The owner isn\'t online, so they\'ll get it by email too.' }}</flux:text>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="paper-airplane">Send</flux:button>
            </div>
        </form>
    </flux:modal>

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

    @if ($isOwnerAdmin)
        <flux:modal name="copy-design" class="w-full max-w-md">
            <form wire:submit="copyDesign" class="space-y-6">
                <div>
                    <flux:heading size="lg">Copy this design to another shop</flux:heading>
                    <flux:text class="mt-2">It replaces any unpublished changes in that shop's website builder. Their live website stays as it is until someone publishes.</flux:text>
                </div>
                <flux:select wire:model="copyTo" label="Copy to" placeholder="Choose a shop…">
                    @foreach ($otherShops as $other)
                        <flux:select.option :value="$other->id">{{ $other->name }}{{ $other->is_demo ? ' (demo)' : '' }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Copy design</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="import-design" class="w-full max-w-md">
            <form wire:submit="importDesign" class="space-y-6">
                <div>
                    <flux:heading size="lg">Import a website design</flux:heading>
                    <flux:text class="mt-2">Use a file from Export on another shop. It replaces any unpublished changes in {{ $shop->name }}'s website builder; the live website stays as it is until someone publishes.</flux:text>
                </div>
                <flux:input type="file" wire:model="importFile" accept=".zip" label="Design file (.zip)" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="importFile,importDesign">Import design</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    @if ($shop->is_demo && $isOwnerAdmin)
        <flux:modal name="delete-demo" class="w-full max-w-md">
            <form wire:submit="deleteDemo" class="space-y-6">
                <div>
                    <flux:heading size="lg">Delete {{ $shop->name }}?</flux:heading>
                    <flux:text class="mt-2">
                        This can't be undone. Its website goes offline straight away, and its services, team, made-up bookings, clients, reviews and photos are deleted.
                    </flux:text>
                </div>
                <flux:input wire:model="confirmName" label="Type the shop's name to confirm" :placeholder="$shop->name" autocomplete="off" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="danger">Delete for good</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    <flux:modal name="give-discount" class="w-full max-w-md">
        <form wire:submit="giveDiscount" class="space-y-6">
            <div>
                <flux:heading size="lg">Give a discount</flux:heading>
                <flux:text class="mt-2">
                    Adds a discount to their subscription in Stripe{{ $shop->subscription_status === 'trialing' ? ', starting with their first payment after the trial' : '' }}.
                    @if ($shop->discount_label)
                        It replaces their current one ({{ $shop->discount_label }}).
                    @endif
                </flux:text>
            </div>
            <flux:radio.group wire:model.live="discountType" label="Type" variant="segmented">
                <flux:radio value="percent" label="Percentage off" />
                <flux:radio value="amount" label="Amount off" />
            </flux:radio.group>
            @if ($discountType === 'percent')
                <flux:input wire:model="discountValue" label="Percentage off" inputmode="numeric" placeholder="20" suffix="%" description="100% makes their payments free." />
            @else
                <flux:input wire:model="discountValue" label="Amount off each payment" inputmode="decimal" placeholder="10.00" :prefix="$currencySymbol" />
            @endif
            <flux:select wire:model="discountMonths" label="How long">
                @foreach ([1, 2, 3, 6, 12] as $n)
                    <flux:select.option :value="$n">Next {{ $n === 1 ? 'payment' : $n.' monthly payments' }}</flux:select.option>
                @endforeach
                <flux:select.option value="forever">Forever</flux:select.option>
            </flux:select>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Give discount</flux:button>
            </div>
        </form>
    </flux:modal>

    @if ($isOwnerAdmin)
        @php($ownerOnTeam = $shop->staff()->where('user_id', $shop->owner_id)->first())
        <flux:modal name="change-owner" class="w-full max-w-md">
            <form wire:submit="changeOwner" class="space-y-5">
                <div>
                    <flux:heading size="lg">Change owner</flux:heading>
                    <flux:text class="mt-2">
                        The new owner gets full control of {{ $shop->name }}: settings, billing, team and clients.
                        {{ $shop->owner->name }} loses access unless they're still on the team.
                    </flux:text>
                </div>
                <flux:input wire:model="newOwnerEmail" type="email" label="New owner's email" required />
                <flux:input wire:model="newOwnerName" label="Their name" description="Only needed if they don't have an account yet; one is made for them." />
                <flux:checkbox wire:model="newOwnerWelcome" label="Email a new account a link to choose their password" />
                @if ($ownerOnTeam)
                    <flux:checkbox wire:model="passTeamPlace" label="Give {{ $shop->owner->name }}'s place in the team to the new owner"
                        description="Their bookings, hours and services move to the new owner, under the new owner's name. Untick to keep {{ $shop->owner->name }} on the team." />
                @endif
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Change owner</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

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
