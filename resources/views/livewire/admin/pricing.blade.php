<?php

use App\Models\PriceChange;
use App\Models\SignupCode;
use App\Services\BillingService;
use App\Services\StripeService;
use App\Support\Money;
use App\Support\PlatformSettings;
use Flux\Flux;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Plans & pricing')] class extends Component {
    public string $base = '';
    public string $extra = '';
    public string $currency = 'gbp';
    public string $appliesTo = 'new';
    public int $notice = 30;

    public int $trialDays = 14;
    public int $graceDays = 14;

    // A new sign-up code, e.g. LAUNCH20: 20% off the first 3 months.
    public string $newCode = '';
    public string $newPercent = '20';
    public int $newMonths = 3;
    public string $newExpires = '';
    public string $newMaxUses = '';
    public string $newNote = '';

    public function mount(): void
    {
        if ($prices = $this->prices) {
            $this->base = Money::toMajor($prices['base']);
            $this->extra = Money::toMajor($prices['extra']);
            $this->currency = $prices['currency'];
        }
        $this->trialDays = config('billing.trial_days');
        $this->graceDays = config('billing.grace_days');
    }

    #[Computed]
    public function prices(): ?array
    {
        return rescue(fn () => app(BillingService::class)->prices(), report: true);
    }

    #[Computed]
    public function subscriberCount(): int
    {
        return app(BillingService::class)->subscribersToMove()->count();
    }

    private function amounts(): array
    {
        $this->validate([
            'base' => ['required', 'numeric', 'min:0', 'max:10000', 'decimal:0,2'],
            'extra' => ['required', 'numeric', 'min:0', 'max:10000', 'decimal:0,2'],
            'currency' => ['required', 'in:gbp,eur,usd,aud,cad'],
            'appliesTo' => ['required', 'in:new,everyone'],
            'notice' => ['required', 'integer', 'min:0', 'max:90'],
        ], [], ['base' => 'monthly price', 'extra' => 'extra team member price']);

        return [Money::toMinor($this->base), Money::toMinor($this->extra)];
    }

    /** Check the form, then ask for confirmation. */
    public function review(): void
    {
        [$base, $extra] = $this->amounts();

        if ($this->prices && $base === $this->prices['base'] && $extra === $this->prices['extra']) {
            $this->addError('base', "Those are the current prices.");

            return;
        }

        Flux::modal('confirm-prices')->show();
    }

    public function changePrices(BillingService $billing): void
    {
        [$base, $extra] = $this->amounts();

        try {
            $change = $billing->changePrices($base, $extra, $this->appliesTo, $this->notice, auth()->user(), $this->currency);
        } catch (\Throwable $e) {
            report($e);
            Flux::modal('confirm-prices')->close();
            Flux::toast('Stripe said: '.$e->getMessage(), variant: 'danger');

            return;
        }

        Log::info('Admin: changed prices', ['admin_id' => auth()->id(), 'price_change_id' => $change->id]);
        unset($this->prices, $this->subscriberCount);
        $this->currency = $change->currency;
        Flux::modal('confirm-prices')->close();
        Flux::toast(match (true) {
            $change->applies_to === 'new' => 'New prices are live for new sign-ups.',
            (bool) $change->applied_at => "New prices are live. {$change->moved_count} subscriber(s) emailed and moved.",
            default => 'New prices are live for new sign-ups. '.count($change->notified_shop_ids ?? []).' subscriber(s) emailed; they move on '.$change->effective_at->format('j F').'.',
        }, variant: 'success');
    }

    public function saveSettings(): void
    {
        $this->validate([
            'trialDays' => ['required', 'integer', 'min:0', 'max:90'],
            'graceDays' => ['required', 'integer', 'min:0', 'max:60'],
        ]);

        PlatformSettings::set(['billing.trial_days' => $this->trialDays, 'billing.grace_days' => $this->graceDays]);
        Log::info('Admin: changed plan settings', ['admin_id' => auth()->id(), 'trial_days' => $this->trialDays, 'grace_days' => $this->graceDays]);
        Flux::toast('Saved.', variant: 'success');
    }

    public function createCode(): void
    {
        $this->newCode = SignupCode::normalise($this->newCode);
        $this->validate([
            'newCode' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/', 'unique:signup_codes,code'],
            'newPercent' => ['required', 'integer', 'min:1', 'max:100'],
            'newMonths' => ['required', 'integer', 'min:1', 'max:24'],
            'newExpires' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'newMaxUses' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'newNote' => ['nullable', 'string', 'max:160'],
        ], ['newCode.regex' => 'Use letters, numbers, - and _ only.', 'newCode.unique' => 'There is already a code called that.'],
            ['newCode' => 'code', 'newPercent' => 'percentage off', 'newMonths' => 'months', 'newExpires' => 'end date', 'newMaxUses' => 'limit']);

        $code = SignupCode::create([
            'code' => $this->newCode,
            'percent_off' => (int) $this->newPercent,
            'months' => $this->newMonths,
            'expires_on' => $this->newExpires ?: null,
            'max_uses' => $this->newMaxUses !== '' ? (int) $this->newMaxUses : null,
            'note' => $this->newNote ?: null,
        ]);

        Log::info('Admin: created a sign-up code', ['admin_id' => auth()->id(), 'code' => $code->code]);
        $this->reset('newCode', 'newExpires', 'newMaxUses', 'newNote');
        Flux::toast("{$code->code} is ready: {$code->label()}.", variant: 'success');
    }

    public function toggleCode(int $id): void
    {
        $code = SignupCode::findOrFail($id);
        $code->update(['is_active' => ! $code->is_active]);
        Log::info('Admin: '.($code->is_active ? 'switched on' : 'switched off').' a sign-up code', ['admin_id' => auth()->id(), 'code' => $code->code]);
    }

    public function deleteCode(int $id): void
    {
        $code = SignupCode::withCount('shops')->findOrFail($id);
        abort_if($code->shops_count > 0, 422, 'Someone has used it: switch it off instead.');
        $code->delete();
    }

    public function with(StripeService $stripe): array
    {
        return [
            'codes' => SignupCode::withCount([
                'shops',
                'shops as subscribed_count' => fn ($q) => $q->whereNotNull('subscription_id'),
                'shops as applied_count' => fn ($q) => $q->whereNotNull('signup_offer_applied_at'),
            ])->latest()->get(),
            'stripeReady' => $stripe->enabled(),
            'money' => fn (?int $minor) => $minor === null ? '—' : Money::format($minor, $this->currency),
            'included' => config('billing.included_barbers'),
            'pending' => PriceChange::pending()->orderBy('effective_at')->get(),
            'history' => PriceChange::with('creator')->latest()->take(20)->get(),
        ];
    }
}; ?>

<div class="max-w-3xl space-y-8">
    <div>
        <flux:heading size="xl">Plans & pricing</flux:heading>
        <flux:subheading>What shops pay for {{ config('app.name') }}.</flux:subheading>
    </div>

    @unless ($stripeReady)
        <flux:callout icon="exclamation-triangle" variant="warning" heading="Add your Stripe secret key (STRIPE_SECRET) to .env to set prices." />
    @endunless

    @foreach ($pending as $change)
        <flux:callout icon="clock" variant="secondary" wire:key="pending-{{ $change->id }}">
            <flux:callout.heading>Price change on {{ $change->effective_at->format('j F Y') }}</flux:callout.heading>
            <flux:callout.text>
                {{ count($change->notified_shop_ids ?? []) }} existing {{ Str::plural('subscriber', count($change->notified_shop_ids ?? [])) }} move to
                {{ $change->money($change->base_amount) }} + {{ $change->money($change->extra_amount) }} per extra team member, from their next bill after that date. They've been emailed.
            </flux:callout.text>
        </flux:callout>
    @endforeach

    {{-- Current --}}
    <section class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <flux:heading size="lg">Current prices</flux:heading>
        @if ($this->prices)
            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between gap-4"><dt>Monthly plan <span class="text-zinc-500">(includes {{ $included }} {{ Str::plural('team member', $included) }})</span></dt><dd class="font-medium">{{ $money($this->prices['base']) }}</dd></div>
                <div class="flex justify-between gap-4"><dt>Each extra team member</dt><dd class="font-medium">{{ $money($this->prices['extra']) }}</dd></div>
            </dl>
            <flux:text class="mt-3 text-xs">Shops that joined at older prices keep theirs unless you move everyone. The number of team members included is set with BILLING_INCLUDED_BARBERS in .env, because changing it would change every shop's bill straight away.</flux:text>
        @else
            <flux:text class="mt-2">No prices yet, so billing is off and every shop is free. Set them below to switch billing on.</flux:text>
        @endif
    </section>

    {{-- Change --}}
    @if ($stripeReady)
        <form wire:submit="review" class="space-y-5 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">{{ $this->prices ? 'Change prices' : 'Set prices' }}</flux:heading>

            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="base" label="Monthly plan" inputmode="decimal" placeholder="29" />
                <flux:input wire:model="extra" label="Each extra team member" inputmode="decimal" placeholder="10" />
                @if (! $this->prices)
                    <flux:select wire:model="currency" label="Currency">
                        @foreach (['gbp' => 'GBP (£)', 'eur' => 'EUR (€)', 'usd' => 'USD ($)', 'aud' => 'AUD (A$)', 'cad' => 'CAD (C$)'] as $code => $label)
                            <flux:select.option :value="$code">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
            </div>

            @if ($this->prices)
                <flux:radio.group wire:model.live="appliesTo" label="Who pays the new prices?">
                    <flux:radio value="new" label="New sign-ups only" description="Shops already subscribed keep what they pay now." />
                    <flux:radio value="everyone" label="Everyone" description="{{ $this->subscriberCount }} current {{ Str::plural('subscriber', $this->subscriberCount) }} are emailed now and move over after the notice period, from their next bill. Free accounts aren't affected." />
                </flux:radio.group>

                @if ($appliesTo === 'everyone')
                    <flux:input type="number" min="0" max="90" wire:model="notice" label="Days' notice" description="30 is fair for a price rise. Use 0 to switch them straight away (e.g. for a price drop)." class="max-w-40" />
                @endif
            @endif

            <flux:button type="submit" variant="primary">Review change</flux:button>
        </form>
    @endif

    {{-- Plan settings --}}
    <form wire:submit="saveSettings" class="space-y-5 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <flux:heading size="lg">Plan settings</flux:heading>
        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input type="number" min="0" max="90" wire:model="trialDays" label="Free trial (days)" description="For new sign-ups. 0 for no trial." />
            <flux:input type="number" min="0" max="60" wire:model="graceDays" label="Grace after a failed payment (days)" description="How long the website stays up while Stripe retries the card." />
        </div>
        <flux:button type="submit">Save settings</flux:button>
    </form>

    {{-- Sign-up codes --}}
    <section class="space-y-5 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <div>
            <flux:heading size="lg">Sign-up codes</flux:heading>
            <flux:text class="mt-1">
                A discount a business gets by entering a code when it subscribes (on the last step of signing up, or on Billing).
                It starts with their first payment after the free trial. You can also share a link that fills the code in:
                <code class="text-xs">{{ route('onboarding.trial') }}?code=YOURCODE</code>
            </flux:text>
        </div>

        @if ($codes->isNotEmpty())
            <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                    <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                        <tr>
                            <th class="px-4 py-2.5">Code</th>
                            <th class="px-4 py-2.5">Offer</th>
                            <th class="px-4 py-2.5">Used</th>
                            <th class="px-4 py-2.5">Ends</th>
                            <th class="px-4 py-2.5"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($codes as $code)
                            @php $problem = $code->problem(); @endphp
                            <tr wire:key="code-{{ $code->id }}" @class(['text-zinc-400' => $problem])>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <span class="font-mono font-semibold">{{ $code->code }}</span>
                                    @if ($problem)
                                        <flux:badge size="sm" color="zinc" class="ml-1">{{ ! $code->is_active ? 'Off' : 'Ended' }}</flux:badge>
                                    @endif
                                    @if ($code->note)
                                        <div class="text-xs text-zinc-500">{{ $code->note }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $code->label() }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    {{ $code->shops_count }}{{ $code->max_uses ? ' of '.$code->max_uses : '' }}
                                    @if ($code->shops_count)
                                        <div class="text-xs text-zinc-500">{{ $code->subscribed_count }} subscribed · {{ $code->applied_count }} discounted</div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $code->expires_on?->format('j M Y') ?? 'Never' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <flux:button size="sm" variant="ghost" wire:click="toggleCode({{ $code->id }})">{{ $code->is_active ? 'Switch off' : 'Switch on' }}</flux:button>
                                    @if (! $code->shops_count)
                                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="deleteCode({{ $code->id }})" wire:confirm="Delete {{ $code->code }}?" aria-label="Delete {{ $code->code }}" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <flux:text class="text-xs">Switching a code off stops new businesses using it. Businesses that already entered it keep their discount.</flux:text>
        @endif

        <form wire:submit="createCode" class="space-y-4 rounded-lg bg-zinc-50 p-4 dark:bg-zinc-800/50">
            <flux:heading>New code</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="newCode" label="Code" placeholder="LAUNCH20" class:input="uppercase font-mono" />
                <flux:input type="number" min="1" max="100" wire:model="newPercent" label="Percentage off" suffix="%" description="100 makes those months free." />
                <flux:select wire:model="newMonths" label="For their first">
                    @foreach ([1, 2, 3, 4, 6, 12] as $m)
                        <flux:select.option :value="$m">{{ $m }} {{ Str::plural('month', $m) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input type="date" wire:model="newExpires" label="Last day to use it" description="Optional." />
                <flux:input type="number" min="1" wire:model="newMaxUses" label="Limit" placeholder="No limit" description="Optional: how many businesses can use it." />
                <flux:input wire:model="newNote" label="Note" placeholder="e.g. Barber expo flyers" description="Only admins see this." />
            </div>
            <flux:button type="submit" variant="primary">Create code</flux:button>
        </form>
    </section>

    {{-- History --}}
    @if ($history->isNotEmpty())
        <section>
            <flux:heading size="lg">History</flux:heading>
            <div class="mt-3 overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
                <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                    <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                        <tr>
                            <th class="px-4 py-3">Changed</th>
                            <th class="px-4 py-3">Plan</th>
                            <th class="px-4 py-3">Extra team member</th>
                            <th class="px-4 py-3">Applies to</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($history as $change)
                            <tr wire:key="change-{{ $change->id }}">
                                <td class="whitespace-nowrap px-4 py-3">
                                    {{ $change->created_at->format('j M Y') }}
                                    <div class="text-xs text-zinc-500">{{ $change->creator?->name ?? 'Terminal' }}</div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($change->previous_base_amount !== null && $change->previous_base_amount !== $change->base_amount)
                                        <span class="text-zinc-400 line-through">{{ $change->money($change->previous_base_amount) }}</span>
                                    @endif
                                    {{ $change->money($change->base_amount) }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($change->previous_extra_amount !== null && $change->previous_extra_amount !== $change->extra_amount)
                                        <span class="text-zinc-400 line-through">{{ $change->money($change->previous_extra_amount) }}</span>
                                    @endif
                                    {{ $change->money($change->extra_amount) }}
                                </td>
                                <td class="px-4 py-3">
                                    @if ($change->applies_to === 'new')
                                        New sign-ups
                                    @elseif ($change->applied_at)
                                        Everyone · {{ $change->moved_count }} moved {{ $change->applied_at->format('j M Y') }}
                                    @else
                                        Everyone · {{ count($change->notified_shop_ids ?? []) }} move on {{ $change->effective_at->format('j M Y') }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <flux:modal name="confirm-prices" class="w-full max-w-md">
        <div class="space-y-5">
            <flux:heading size="lg">{{ $this->prices ? 'Change prices?' : 'Switch billing on?' }}</flux:heading>
            <ul class="list-disc space-y-2 pl-5 text-sm">
                <li>New sign-ups pay <strong>{{ is_numeric($base) ? $money(\App\Support\Money::toMinor($base)) : $base }}</strong> a month (includes {{ $included }} {{ Str::plural('team member', $included) }}), plus <strong>{{ is_numeric($extra) ? $money(\App\Support\Money::toMinor($extra)) : $extra }}</strong> per extra team member.</li>
                @if (! $this->prices)
                    <li>Every existing shop will need to subscribe (with a {{ $trialDays }}-day free trial) to keep using {{ config('app.name') }}. Mark any shop as free in Shops first if it shouldn't pay.</li>
                @elseif ($appliesTo === 'everyone')
                    <li>{{ $this->subscriberCount }} current {{ Str::plural('subscriber', $this->subscriberCount) }} get an email now, with their new monthly total.</li>
                    <li>{{ $notice > 0 ? 'On '.now()->addDays($notice)->format('j F Y').' they' : 'They' }} move to the new prices from their next bill. Nothing extra is charged at the moment of the switch.</li>
                @else
                    <li>Current subscribers keep what they pay now.</li>
                @endif
            </ul>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" wire:click="changePrices">Confirm</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
