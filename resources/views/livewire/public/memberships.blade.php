<?php

use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Shop;
use App\Services\Memberships;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/** A shop's monthly memberships, on its own website: join one, or manage yours. */
new class extends Component {
    #[Locked]
    public Shop $shop;

    public ?string $message = null;

    public function mount(Shop $shop): void
    {
        abort_unless($shop->is_published || Auth::user()?->canAccessShop($shop), 404);
        $this->shop = $shop;
    }

    public function rendering($view): void
    {
        $view->layout('components.layouts.shop', ['shop' => $this->shop, 'site' => $this->shop->site(), 'preview' => false])
            ->title('Memberships – '.$this->shop->name);
    }

    #[Computed]
    public function plans()
    {
        return Memberships::plansFor($this->shop);
    }

    /** The signed-in client's current (or most recent) membership here. */
    #[Computed]
    public function mine(): ?Membership
    {
        return Auth::check()
            ? Membership::where('shop_id', $this->shop->id)->whereIn('status', [Membership::ACTIVE, Membership::PAST_DUE])
                ->whereHas('customer', fn ($q) => $q->where('user_id', Auth::id()))->latest('id')->first()
            : null;
    }

    public function join(int $planId, Memberships $memberships): void
    {
        if (! Auth::check()) {
            $this->redirect($this->shop->loginUrl(parse_url($this->shop->membershipsUrl(), PHP_URL_PATH)));

            return;
        }

        $plan = MembershipPlan::where('shop_id', $this->shop->id)->where('is_active', true)->findOrFail($planId);
        abort_unless($this->shop->canTakePayments(), 409);

        if ($this->mine) {
            $this->message = 'You\'re already a member. To switch plans, cancel this one first.';

            return;
        }

        try {
            $this->redirect($memberships->start($plan, Auth::user())->url);
        } catch (\Stripe\Exception\ApiErrorException $e) {
            Log::error('Membership checkout failed', ['plan' => $plan->id, 'error' => $e->getMessage()]);
            $this->message = 'We couldn\'t start the payment. Please try again in a moment.';
        }
    }

    public function cancel(Memberships $memberships): void
    {
        $membership = $this->mine ?? abort(404);
        $memberships->cancel($membership);
        unset($this->mine);
        $this->message = 'Your membership will end on '.$membership->fresh()->current_period_end->format('j F').'. You can use it until then.';
    }

    public function resume(Memberships $memberships): void
    {
        $membership = $this->mine ?? abort(404);
        $memberships->resume($membership);
        unset($this->mine);
        $this->message = 'Your membership will carry on.';
    }

    public function updateCard(Memberships $memberships): void
    {
        $membership = $this->mine ?? abort(404);
        $this->redirect($memberships->cardUpdateUrl($membership, $this->shop->membershipsUrl()));
    }
}; ?>

<div class="mx-auto max-w-5xl px-4 py-12 sm:py-16">
    <div class="text-center">
        <h1 class="site-heading text-3xl font-bold sm:text-4xl">Memberships</h1>
        <p class="mx-auto mt-3 max-w-2xl text-lg text-(--site-muted)">Join for a monthly price and your visits are covered. Cancel any time; it runs to the end of the month you've paid for.</p>
    </div>

    @if ($message || session('status'))
        <div class="mx-auto mt-8 flex max-w-2xl items-start gap-3 rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-4 text-sm" role="status">
            <flux:icon.check-circle class="size-5 shrink-0 text-(--brand)" />
            <span>{{ $message ?? session('status') }}</span>
        </div>
    @endif

    @if ($m = $this->mine)
        <div class="mx-auto mt-8 max-w-2xl rounded-(--site-radius) border border-(--brand) bg-(--site-surface) p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-sm text-(--site-muted)">Your membership</p>
                    <h2 class="site-heading text-xl font-semibold">{{ $m->name }}</h2>
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach ($m->benefits() as $line)
                            <li class="flex gap-2"><flux:icon.check variant="micro" class="mt-0.5 text-(--brand)" /> {{ $line }}</li>
                        @endforeach
                    </ul>
                </div>
                <flux:badge :color="$m->status === Membership::PAST_DUE ? 'red' : ($m->cancel_at_period_end ? 'amber' : 'green')">{{ $m->statusLabel() }}</flux:badge>
            </div>
            <p class="mt-4 text-sm text-(--site-muted)">
                @if ($m->status === Membership::PAST_DUE)
                    Your last payment didn't go through, so your benefits are paused. Update your card and we'll try again.
                @elseif ($m->cancel_at_period_end)
                    It ends on {{ $m->current_period_end?->format('j F Y') }}.
                @else
                    {{ $shop->formatMoney($m->price) }} a month, next taken on {{ $m->current_period_end?->format('j F Y') }}.
                    @if ($m->visits !== null && $m->service_ids)
                        {{ max(0, $m->visits - $m->visitsUsed(now())) }} of {{ $m->visits }} visits left this month.
                    @endif
                @endif
            </p>
            <div class="mt-4 flex flex-wrap gap-2 text-sm">
                <a href="{{ $shop->bookingUrl() }}#services" class="rounded-(--site-radius) bg-(--btn) px-4 py-2 font-semibold text-(--btn-fg) hover:opacity-90">Book now</a>
                <button type="button" wire:click="updateCard" class="rounded-(--site-radius) border border-(--site-border) px-4 py-2 font-medium hover:bg-(--site-alt)">Update card</button>
                @if ($m->cancel_at_period_end)
                    <button type="button" wire:click="resume" class="rounded-(--site-radius) border border-(--site-border) px-4 py-2 font-medium hover:bg-(--site-alt)">Keep my membership</button>
                @elseif ($m->status === Membership::ACTIVE)
                    <button type="button" wire:click="cancel" wire:confirm="Cancel your membership? It carries on until {{ $m->current_period_end?->format('j F') }}, and no more payments are taken." class="px-4 py-2 font-medium text-(--site-muted) hover:text-red-600">Cancel membership</button>
                @endif
            </div>
        </div>
    @endif

    @if ($this->plans->isEmpty())
        <p class="mt-12 text-center text-(--site-muted)">There are no memberships to join at the moment.</p>
    @elseif (! $shop->canTakePayments())
        <p class="mt-12 text-center text-(--site-muted)">Memberships can't be joined online just yet. Ask us at your next visit.</p>
    @else
        <div class="mt-12 flex flex-wrap justify-center gap-5">
            @foreach ($this->plans as $plan)
                <div class="flex w-full max-w-sm flex-col rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6" wire:key="plan-{{ $plan->id }}">
                    <h2 class="site-heading text-xl font-semibold">{{ $plan->name }}</h2>
                    <p class="mt-2"><span class="text-3xl font-bold">{{ $shop->formatMoney($plan->price) }}</span> <span class="text-(--site-muted)">a month</span></p>
                    <ul class="mt-4 flex-1 space-y-2 text-sm">
                        @foreach ($plan->benefits() as $line)
                            <li class="flex gap-2"><flux:icon.check variant="micro" class="mt-0.5 shrink-0 text-(--brand)" /> {{ $line }}</li>
                        @endforeach
                        @if ($plan->description)
                            <li class="text-(--site-muted)">{{ $plan->description }}</li>
                        @endif
                    </ul>
                    @unless ($this->mine)
                        <button type="button" wire:click="join({{ $plan->id }})" wire:loading.attr="disabled" class="mt-6 rounded-(--site-radius) bg-(--btn) px-4 py-3 text-sm font-semibold text-(--btn-fg) hover:opacity-90">
                            {{ auth()->check() ? 'Join' : 'Log in to join' }}
                        </button>
                    @endunless
                </div>
            @endforeach
        </div>
        <p class="mt-8 text-center text-xs text-(--site-muted)">Paid monthly by card through Stripe. Benefits apply automatically when you book online while signed in, or when we book you in.</p>
    @endif
</div>
