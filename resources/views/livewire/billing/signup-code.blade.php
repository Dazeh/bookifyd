<?php

use App\Services\BillingService;
use App\Support\CurrentShop;
use Livewire\Volt\Component;

/**
 * "Have a code?" before a shop's first subscription: the last step of signing up, and Billing.
 * A link with ?code=LAUNCH20 fills it in and applies it.
 */
new class extends Component {
    public string $code = '';

    public bool $open = false;

    public function mount(BillingService $billing): void
    {
        $shop = CurrentShop::getOrFail();

        if (filled($fromLink = request()->query('code')) && is_string($fromLink) && $billing->canUseSignupCode($shop) && $shop->owner_id === auth()->id()) {
            $this->code = mb_substr($fromLink, 0, 40);
            $this->open = true;
            $this->apply($billing);
        }
    }

    public function apply(BillingService $billing): void
    {
        $shop = CurrentShop::getOrFail();
        abort_unless($shop->owner_id === auth()->id(), 403);

        $this->resetErrorBag();
        $this->validate(['code' => ['required', 'string', 'max:40']], [], ['code' => 'code']);

        if ($problem = $billing->redeemSignupCode($shop, $this->code)) {
            $this->addError('code', $problem);

            return;
        }

        $this->reset('code', 'open');
    }

    public function remove(BillingService $billing): void
    {
        $shop = CurrentShop::getOrFail();
        abort_unless($shop->owner_id === auth()->id(), 403);

        $billing->removeSignupCode($shop);
    }

    public function with(BillingService $billing): array
    {
        $shop = CurrentShop::getOrFail()->fresh(['signupCode']);

        return [
            'available' => $billing->canUseSignupCode($shop) && $shop->owner_id === auth()->id(),
            'applied' => $billing->offerFor($shop),
            'appliedCode' => $shop->signupCode?->code,
        ];
    }
}; ?>

<div>
    @if ($available)
        @if ($applied)
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="inline-flex items-center gap-2 rounded-full bg-green-100 px-3 py-1 text-sm font-semibold text-green-800 dark:bg-green-500/15 dark:text-green-300">
                    <flux:icon.gift variant="mini" class="size-4" />
                    {{ $appliedCode ? $appliedCode.': ' : '' }}{{ $applied }}
                </span>
                <button type="button" wire:click="remove" class="text-sm text-zinc-500 underline-offset-2 hover:underline dark:text-zinc-400">Remove</button>
            </div>
            <p class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400">It starts with your first payment.</p>
        @elseif (! $open)
            <button type="button" wire:click="$set('open', true)" class="text-sm font-medium text-brand underline-offset-2 hover:underline dark:text-brand-light">Have a code?</button>
        @else
            <form wire:submit="apply" class="flex max-w-sm items-start gap-2">
                <div class="flex-1">
                    <flux:input wire:model="code" placeholder="Enter your code" aria-label="Sign-up code" autocomplete="off" class:input="uppercase" autofocus />
                    <flux:error name="code" />
                </div>
                <flux:button type="submit">Apply</flux:button>
            </form>
        @endif
    @endif
</div>
