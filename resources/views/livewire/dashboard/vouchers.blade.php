<?php

use App\Models\GiftVoucher;
use App\Services\GiftVouchers;
use App\Support\CurrentShop;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/** Gift vouchers: selling them on the website, and looking them up and marking them off in the shop. */
new #[Title('Gift vouchers')] class extends Component {
    use WithPagination;

    /** A code to look up (also from the "voucher sold" email's link). */
    #[Url(as: 'voucher')]
    public string $code = '';

    public ?int $selectedId = null;

    /** Taking money off the selected voucher, in pounds (or the shop's currency). */
    public string $take = '';
    public string $takeNote = '';

    public string $filter = 'active';

    // Settings
    public bool $sellOnline = false;
    public array $amounts = [];
    public string $newAmount = '';
    public int $months = 12;

    public function mount(): void
    {
        $shop = CurrentShop::getOrFail();
        $this->sellOnline = $shop->vouchers_enabled;
        $this->amounts = array_map(fn ($a) => Money::toMajor($a), GiftVouchers::amounts($shop));
        $this->months = array_key_exists($shop->voucher_months, GiftVouchers::MONTHS) ? $shop->voucher_months : 12;

        if ($this->code !== '') {
            $this->find();
        }
    }

    #[Computed]
    public function shop()
    {
        return CurrentShop::getOrFail();
    }

    #[Computed]
    public function selected(): ?GiftVoucher
    {
        return $this->selectedId ? $this->shop->giftVouchers()->with('uses.user', 'uses.booking')->find($this->selectedId) : null;
    }

    public function find(): void
    {
        $this->resetErrorBag();
        $voucher = GiftVoucher::findForShop($this->shop, $this->code);
        if (! $voucher || $voucher->status === GiftVoucher::PENDING) {
            $this->addError('code', 'No voucher with that code. Check it and try again.');
            $this->selectedId = null;

            return;
        }

        $this->select($voucher->id);
    }

    public function select(int $id): void
    {
        $voucher = $this->shop->giftVouchers()->where('status', '!=', GiftVoucher::PENDING)->findOrFail($id);
        $this->selectedId = $voucher->id;
        $this->code = $voucher->displayCode();
        $this->take = $voucher->isUsable() ? Money::toMajor($voucher->balance) : '';
        $this->takeNote = '';
        unset($this->selected);
    }

    public function closeVoucher(): void
    {
        $this->selectedId = null;
        $this->code = '';
        unset($this->selected);
    }

    /** Mark money off the voucher, for a visit paid in the shop. */
    public function spend(GiftVouchers $vouchers): void
    {
        $voucher = $this->selected ?? abort(404);
        $this->validate(['take' => ['required', 'regex:/^\d{1,5}(\.\d{1,2})?$/'], 'takeNote' => ['nullable', 'string', 'max:120']],
            ['take.regex' => 'Enter an amount like 25 or 12.50.']);

        $amount = Money::toMinor($this->take);
        if ($amount > $voucher->balance) {
            throw ValidationException::withMessages(['take' => 'Only '.$this->shop->formatMoney($voucher->balance).' is left on it.']);
        }

        $taken = $vouchers->spend($voucher, $amount, by: auth()->user(), note: trim($this->takeNote) ?: null, field: 'take');
        unset($this->selected);
        $this->take = $this->selected->isUsable() ? Money::toMajor($this->selected->balance) : '';
        $this->takeNote = '';
        Flux::toast(variant: 'success', text: $this->shop->formatMoney($taken).' taken off. '.$this->shop->formatMoney($this->selected->balance).' left.');
    }

    public function refund(GiftVouchers $vouchers): void
    {
        $voucher = $this->selected ?? abort(404);
        abort_unless($voucher->isUnused(), 422);

        try {
            $vouchers->refund($voucher, auth()->user());
        } catch (\Throwable $e) {
            report($e);
            Flux::toast(variant: 'danger', text: 'Stripe couldn\'t refund it. Try again, or refund it in your Stripe dashboard.');

            return;
        }

        unset($this->selected);
        Flux::toast(variant: 'success', text: 'Refunded. The buyer gets their money back in 5 to 10 days.');
    }

    public function addAmount(): void
    {
        $this->validate(['newAmount' => ['required', 'regex:/^\d{1,4}(\.\d{1,2})?$/']], ['newAmount.regex' => 'Enter an amount like 25 or 37.50.']);
        if (count($this->amounts) >= GiftVouchers::MAX_AMOUNTS) {
            throw ValidationException::withMessages(['newAmount' => 'Up to '.GiftVouchers::MAX_AMOUNTS.' amounts.']);
        }
        if (Money::toMinor($this->newAmount) < 100) {
            throw ValidationException::withMessages(['newAmount' => 'At least '.$this->shop->formatMoney(100).'.']);
        }

        $this->amounts[] = $this->newAmount;
        $this->newAmount = '';
        $this->saveSettings();
    }

    public function removeAmount(int $index): void
    {
        array_splice($this->amounts, $index, 1);
        $this->saveSettings();
    }

    public function updatedSellOnline(): void
    {
        $this->saveSettings();
    }

    public function updatedMonths(): void
    {
        $this->saveSettings();
    }

    private function saveSettings(): void
    {
        $this->validate(['months' => ['required', 'integer', Rule::in(array_keys(GiftVouchers::MONTHS))]]);
        if ($this->sellOnline && ! $this->shop->canTakePayments()) {
            $this->sellOnline = false;
        }

        $amounts = array_values(array_unique(array_map(fn ($a) => Money::toMinor($a), $this->amounts)));
        sort($amounts);
        $this->shop->forceFill(['vouchers_enabled' => $this->sellOnline, 'voucher_amounts' => $amounts ?: null, 'voucher_months' => $this->months])->save();
        $this->amounts = array_map(fn ($a) => Money::toMajor($a), GiftVouchers::amounts($this->shop));

        Flux::toast(variant: 'success', text: 'Saved.');
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        $shop = $this->shop;
        $query = $shop->giftVouchers()->where('status', '!=', GiftVoucher::PENDING)->latest('paid_at');
        match ($this->filter) {
            'active' => $query->where('status', GiftVoucher::ACTIVE)->where('balance', '>', 0)->where('expires_at', '>', now()),
            'finished' => $query->where(fn ($q) => $q->where('status', '!=', GiftVoucher::ACTIVE)->orWhere('balance', 0)->orWhere('expires_at', '<=', now())),
            default => null,
        };

        $sold = $shop->giftVouchers()->whereIn('status', [GiftVoucher::ACTIVE]);

        return [
            'shop' => $shop,
            'platformOn' => GiftVouchers::enabled(),
            'selling' => GiftVouchers::sellsOnline($shop),
            'vouchers' => $query->paginate(20),
            'hasAny' => $shop->giftVouchers()->where('status', '!=', GiftVoucher::PENDING)->exists(),
            'outstanding' => (int) (clone $sold)->where('expires_at', '>', now())->sum('balance'),
            'soldTotal' => (int) (clone $sold)->sum('amount'),
        ];
    }
}; ?>

<div class="max-w-4xl space-y-8">
    <div>
        <flux:heading size="xl">Gift vouchers</flux:heading>
        <flux:subheading>Sell vouchers on your website, paid straight into your Stripe account. Clients use them when they book online, or you mark them off here.</flux:subheading>
    </div>

    @if (! $platformOn && ! $hasAny)
        <flux:callout icon="gift" heading="Gift vouchers are coming soon">
            <flux:callout.text>Selling gift vouchers on your website isn't switched on yet. We'll let you know when it is.</flux:callout.text>
        </flux:callout>
    @else
        {{-- Look up a voucher --}}
        <section class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">Use a voucher in the shop</flux:heading>
            <form wire:submit="find" class="mt-4 flex items-start gap-2">
                <flux:input wire:model="code" placeholder="Voucher code, e.g. 7KQ2-M9XD-HP4R" class="flex-1" autocomplete="off" aria-label="Voucher code" />
                <flux:button type="submit" variant="primary" icon="magnifying-glass">Find</flux:button>
            </form>
            <flux:error name="code" class="mt-1" />

            @if ($v = $this->selected)
                <div class="mt-5 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" wire:key="voucher-{{ $v->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="font-mono text-lg font-semibold">{{ $v->displayCode() }}</div>
                            <flux:text class="text-sm">
                                For {{ $v->holderName() }}{{ $v->recipient_name ? ', from '.$v->buyer_name : '' }} · bought {{ $v->paid_at?->timezone($shop->timezone)->format('j M Y') }}
                                · valid until {{ $v->expires_at?->timezone($shop->timezone)->format('j M Y') }}
                            </flux:text>
                        </div>
                        <div class="text-right">
                            <div class="text-2xl font-bold tabular-nums">{{ $shop->formatMoney($v->balance) }}</div>
                            <flux:text class="text-xs">left of {{ $shop->formatMoney($v->amount) }}</flux:text>
                        </div>
                    </div>

                    @if ($problem = $v->problem())
                        <flux:callout class="mt-4" variant="warning" icon="exclamation-triangle" :heading="$problem" />
                    @else
                        <form wire:submit="spend" class="mt-4 grid gap-3 sm:grid-cols-[10rem_1fr_auto] sm:items-start">
                            <flux:input wire:model="take" label="Take off" inputmode="decimal" />
                            <flux:input wire:model="takeNote" label="Note (optional)" placeholder="e.g. Cut and colour" maxlength="120" />
                            <flux:button type="submit" variant="primary" class="sm:mt-6">Take it off</flux:button>
                        </form>
                    @endif

                    @if ($v->uses->isNotEmpty())
                        <div class="mt-5">
                            <flux:heading size="sm">History</flux:heading>
                            <ul class="mt-2 divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                                @foreach ($v->uses as $use)
                                    <li class="flex justify-between gap-3 py-2" wire:key="use-{{ $use->id }}">
                                        <span>
                                            {{ $use->created_at->timezone($shop->timezone)->format('j M Y, H:i') }}
                                            <span class="text-zinc-500">· {{ $use->note ?: ($use->booking ? 'Booking '.$use->booking->reference : 'In the shop') }}{{ $use->user ? ' · '.$use->user->name : '' }}</span>
                                        </span>
                                        <span class="tabular-nums {{ $use->amount < 0 ? 'text-green-600' : '' }}">{{ $use->amount < 0 ? '+'.$shop->formatMoney(-$use->amount) : '−'.$shop->formatMoney($use->amount) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="mt-4 flex flex-wrap justify-between gap-2">
                        <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="$v->url()" target="_blank">See the voucher</flux:button>
                        <div class="flex gap-2">
                            @if ($v->isUnused())
                                <flux:button size="sm" variant="danger" wire:click="refund" wire:confirm="Refund {{ $shop->formatMoney($v->amount) }} to {{ $v->buyer_name }}? The voucher stops working.">Refund</flux:button>
                            @endif
                            <flux:button size="sm" variant="ghost" wire:click="closeVoucher">Close</flux:button>
                        </div>
                    </div>
                </div>
            @endif
        </section>

        {{-- Selling --}}
        <section class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">Selling on your website</flux:heading>
            @if (! $platformOn)
                <flux:text class="mt-2 text-sm">Selling new vouchers is switched off for now. Vouchers you've sold can still be used here.</flux:text>
            @else
                @if ($why = \App\Services\GiftVouchers::whyNotSelling($shop))
                    <flux:callout class="mt-4" :icon="$shop->canTakePayments() ? 'information-circle' : 'credit-card'" heading="Not selling yet">
                        <flux:callout.text>
                            {{ $why }}
                            @unless ($shop->canTakePayments())
                                <flux:link :href="route('dashboard.settings').'#payments'" wire:navigate>Go to Settings → Payments</flux:link>.
                            @endunless
                        </flux:callout.text>
                    </flux:callout>
                @else
                    <flux:callout class="mt-4" variant="success" icon="check-circle" heading="Selling on your website" />
                @endif
                <div class="mt-4 space-y-5">
                    <flux:switch wire:model.live="sellOnline" label="Sell gift vouchers on my website" :disabled="! $shop->canTakePayments()"
                        description="Adds a Gift vouchers page to your website. Add the Gift vouchers section in the website builder to show them on your home page too." />

                    <div>
                        <flux:label>Amounts</flux:label>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            @foreach ($amounts as $i => $a)
                                <span class="inline-flex items-center gap-1 rounded-full border border-zinc-200 py-1 pl-3 pr-1 text-sm dark:border-zinc-700" wire:key="amt-{{ $i }}-{{ $a }}">
                                    {{ $shop->formatMoney(\App\Support\Money::toMinor($a)) }}
                                    <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeAmount({{ $i }})" aria-label="Remove {{ $a }}" />
                                </span>
                            @endforeach
                            @if (count($amounts) < \App\Services\GiftVouchers::MAX_AMOUNTS)
                                <form wire:submit="addAmount" class="flex items-center gap-1">
                                    <flux:input size="sm" wire:model="newAmount" placeholder="Add, e.g. 75" class="w-28" inputmode="decimal" aria-label="New amount" />
                                    <flux:button size="sm" type="submit" icon="plus" aria-label="Add amount" />
                                </form>
                            @endif
                        </div>
                        <flux:error name="newAmount" class="mt-1" />
                    </div>

                    <flux:select wire:model.live="months" label="Vouchers last for" class="max-w-xs">
                        @foreach (\App\Services\GiftVouchers::MONTHS as $value => $label)
                            <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    @if ($selling)
                        <flux:text class="text-sm">Your voucher page: <flux:link :href="\App\Services\GiftVouchers::buyUrl($shop)" target="_blank">{{ preg_replace('#^https?://#', '', \App\Services\GiftVouchers::buyUrl($shop)) }}</flux:link></flux:text>
                    @endif
                </div>
            @endif
        </section>

        {{-- Sold --}}
        @if ($hasAny)
            <section class="space-y-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <flux:heading size="lg">Vouchers sold</flux:heading>
                        <flux:text class="text-sm">{{ $shop->formatMoney($soldTotal) }} sold · {{ $shop->formatMoney($outstanding) }} still to be spent</flux:text>
                    </div>
                    <flux:radio.group wire:model.live="filter" variant="segmented" size="sm">
                        <flux:radio value="active" label="Active" />
                        <flux:radio value="finished" label="Used or expired" />
                        <flux:radio value="all" label="All" />
                    </flux:radio.group>
                </div>
                <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
                    <table class="w-full text-sm">
                        <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/50">
                            <tr><th class="px-4 py-2">Code</th><th class="px-4 py-2">For</th><th class="px-4 py-2 text-right">Left</th><th class="px-4 py-2">Expires</th><th class="px-4 py-2">Status</th></tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @forelse ($vouchers as $voucher)
                                <tr wire:key="row-{{ $voucher->id }}" wire:click="select({{ $voucher->id }})" class="cursor-pointer hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                                    <td class="whitespace-nowrap px-4 py-3 font-mono">{{ $voucher->displayCode() }}</td>
                                    <td class="px-4 py-3">{{ $voucher->holderName() }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $shop->formatMoney($voucher->balance) }} <span class="text-zinc-500">/ {{ $shop->formatMoney($voucher->amount) }}</span></td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $voucher->expires_at?->timezone($shop->timezone)->format('j M Y') }}</td>
                                    <td class="px-4 py-3"><flux:badge size="sm" :color="match ($voucher->statusLabel()) { 'Active' => 'green', 'Part used' => 'blue', default => 'zinc' }">{{ $voucher->statusLabel() }}</flux:badge></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-8 text-center text-zinc-500">None here.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $vouchers->links() }}
            </section>
        @endif
    @endif
</div>
