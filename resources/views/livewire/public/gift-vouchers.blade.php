<?php

use App\Models\Shop;
use App\Services\GiftVouchers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/** Buying a gift voucher on a shop's website: paid through Stripe Checkout to the shop's own account. */
new class extends Component {
    #[Locked]
    public Shop $shop;

    #[Url]
    public ?int $amount = null;

    /** 'someone' (a gift) or 'me'. */
    public string $for = 'someone';

    public string $recipientName = '';
    public string $recipientEmail = '';
    public string $message = '';
    public string $buyerName = '';
    public string $buyerEmail = '';

    public function mount(Shop $shop): void
    {
        abort_unless($shop->is_published || Auth::user()?->canAccessShop($shop), 404);
        $this->shop = $shop;
        $this->buyerName = (string) Auth::user()?->name;
        $this->buyerEmail = (string) Auth::user()?->email;

        if (! in_array($this->amount, GiftVouchers::amounts($shop), true)) {
            $this->amount = GiftVouchers::amounts($shop)[1] ?? GiftVouchers::amounts($shop)[0] ?? null;
        }
    }

    public function rendering($view): void
    {
        $view->layout('components.layouts.shop', ['shop' => $this->shop, 'site' => $this->shop->site(), 'preview' => false])
            ->title('Gift vouchers – '.$this->shop->name);
    }

    public function buy(GiftVouchers $vouchers): void
    {
        abort_unless(GiftVouchers::sellsOnline($this->shop), 404);

        $gift = $this->for === 'someone';
        $this->validate([
            'amount' => ['required', 'integer', Rule::in(GiftVouchers::amounts($this->shop))],
            'recipientName' => [$gift ? 'required' : 'nullable', 'string', 'max:120'],
            'recipientEmail' => ['nullable', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:300'],
            'buyerName' => ['required', 'string', 'max:120'],
            'buyerEmail' => ['required', 'email', 'max:255'],
        ], ['amount.required' => 'Choose an amount.', 'recipientName.required' => 'Who is it for?']);

        $key = 'voucher:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('buyerEmail', 'Too many attempts. Please try again later.');

            return;
        }
        RateLimiter::hit($key, 3600);

        try {
            $session = $vouchers->startPurchase($this->shop, [
                'amount' => (int) $this->amount,
                'buyer_name' => trim($this->buyerName),
                'buyer_email' => strtolower(trim($this->buyerEmail)),
                'recipient_name' => $gift ? trim($this->recipientName) : null,
                'recipient_email' => $gift ? strtolower(trim($this->recipientEmail)) : null,
                'message' => $gift ? trim($this->message) : null,
            ]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Voucher checkout failed', ['shop' => $this->shop->id, 'error' => $e->getMessage()]);
            $this->addError('buyerEmail', 'We couldn\'t start the payment. Please try again in a moment.');

            return;
        }

        $this->redirect($session->url);
    }

    public function with(): array
    {
        return ['amounts' => GiftVouchers::amounts($this->shop), 'selling' => GiftVouchers::sellsOnline($this->shop)];
    }
}; ?>

<div>
    <section class="border-b border-(--site-border) bg-(--site-alt)">
        <div class="mx-auto max-w-3xl px-4 py-8">
            <h1 class="site-heading text-3xl font-bold">Gift vouchers</h1>
            <p class="mt-2 text-(--site-muted)">A {{ $shop->name }} voucher, to spend on any service. Emailed straight away, ready to print or forward.</p>
        </div>
    </section>

    <div class="mx-auto max-w-3xl px-4 py-10">
        @if (! $selling)
            <div class="rounded-(--site-radius) border border-dashed border-(--site-border) p-8 text-center text-(--site-muted)">
                {{ $shop->name }} isn't selling gift vouchers online right now.
                @if ($shop->phone)
                    Call <a href="tel:{{ $shop->phone }}" class="font-semibold text-(--site-text) underline">{{ $shop->phone }}</a> to ask about one.
                @endif
            </div>
        @else
            <form wire:submit="buy" class="space-y-8">
                <fieldset>
                    <legend class="site-heading mb-3 text-lg font-semibold">Choose an amount</legend>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach ($amounts as $value)
                            <label wire:key="amount-{{ $value }}" @class([
                                'relative flex aspect-[8/5] cursor-pointer flex-col justify-between overflow-hidden rounded-[max(var(--site-radius),0.75rem)] p-4 transition',
                                'bg-(--btn) text-(--btn-fg) shadow-md ring-2 ring-(--btn) ring-offset-2 ring-offset-(--site-bg)' => (int) $amount === $value,
                                'border border-(--site-border) bg-(--site-surface) hover:border-(--btn)' => (int) $amount !== $value,
                            ])>
                                <input type="radio" wire:model.live="amount" value="{{ $value }}" class="sr-only" />
                                <span class="flex items-center justify-between text-[11px] font-semibold uppercase tracking-wider opacity-80">
                                    <span class="truncate">{{ $shop->name }}</span><flux:icon.gift class="size-4 shrink-0" />
                                </span>
                                <span class="text-3xl font-bold tracking-tight">{{ $shop->formatMoney($value) }}</span>
                            </label>
                        @endforeach
                    </div>
                    <flux:error name="amount" class="mt-2" />
                </fieldset>

                <fieldset class="space-y-4">
                    <legend class="site-heading mb-3 text-lg font-semibold">Who's it for?</legend>
                    <flux:radio.group wire:model.live="for" variant="segmented">
                        <flux:radio value="someone" label="Someone else" />
                        <flux:radio value="me" label="Me" />
                    </flux:radio.group>

                    @if ($for === 'someone')
                        <div class="grid gap-5 sm:grid-cols-2">
                            <flux:input wire:model="recipientName" label="Their name" maxlength="120" required />
                            <flux:input wire:model="recipientEmail" type="email" label="Their email (optional)" maxlength="255"
                                description="We'll email it to them now. Leave empty to give it yourself." />
                        </div>
                        <flux:textarea wire:model="message" label="A message (optional)" rows="3" maxlength="300" placeholder="e.g. Happy birthday! Treat yourself. Love, Sam x" />
                    @endif
                </fieldset>

                <fieldset class="space-y-4">
                    <legend class="site-heading mb-3 text-lg font-semibold">Your details</legend>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <flux:input wire:model="buyerName" label="Your name" autocomplete="name" maxlength="120" required />
                        <flux:input wire:model="buyerEmail" type="email" label="Your email" autocomplete="email" maxlength="255" required
                            description="For your receipt and a copy of the voucher." />
                    </div>
                </fieldset>

                <div class="space-y-3">
                    <button type="submit" class="w-full rounded-(--site-radius) bg-(--btn) px-4 py-3 text-sm font-semibold text-(--btn-fg) transition hover:opacity-90 disabled:opacity-60" wire:loading.attr="disabled" wire:target="buy">
                        <span wire:loading.remove wire:target="buy">Continue to pay{{ $amount ? ' '.$shop->formatMoney((int) $amount) : '' }}</span>
                        <span wire:loading wire:target="buy">Opening secure payment…</span>
                    </button>
                    <p class="text-center text-xs text-(--site-muted)">
                        Paid securely to {{ $shop->name }} through Stripe. Valid for {{ \App\Services\GiftVouchers::MONTHS[$shop->voucher_months] ?? $shop->voucher_months.' months' }} on any service.
                        See {{ config('app.name') }}'s <a href="{{ \App\Support\MainSite::route('terms') }}" target="_blank" class="underline">terms</a>
                        and <a href="{{ \App\Support\MainSite::route('privacy') }}" target="_blank" class="underline">privacy policy</a>.
                    </p>
                </div>
            </form>
        @endif
    </div>
</div>
