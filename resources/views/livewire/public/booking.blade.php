<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\BookingService;
use App\Models\Shop;
use App\Support\MainSite;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

/** A client's booking: shown on the shop's own website, in its template. */
new class extends Component {
    public Booking $booking;

    public bool $confirmingCancel = false;

    public function mount(Booking $booking): void
    {
        // On a shop's subdomain, only that shop's bookings.
        if ($slug = request()->route('shop')) {
            abort_unless(($slug instanceof Shop ? $slug->slug : $slug) === $booking->shop->slug, 404);
        }

        $this->booking = $booking->load('shop', 'service', 'extras', 'staff', 'customer', 'review');

        // Booked as a guest, now signed in with the same email: opening the booking's private
        // link proves it's theirs, so add it (and their history with this shop) to their account.
        $customer = $this->booking->customer;
        $user = Auth::user();
        if ($user && ! $customer->user_id && $customer->email && strtolower($customer->email) === strtolower($user->email)) {
            $customer->forceFill(['user_id' => $user->id])->save();
        }
    }

    public function rendering($view): void
    {
        $shop = $this->booking->shop;

        $view->layout('components.layouts.shop', ['shop' => $shop, 'site' => $shop->site(), 'preview' => false])
            ->title('Booking '.$this->booking->reference.' – '.$shop->name);
    }

    public function cancel(BookingService $bookings): void
    {
        abort_unless($this->booking->canBeCancelledBy(Auth::user()), 403);

        $bookings->cancel($this->booking, 'customer', 'Cancelled by customer online');
        $this->booking->refresh();
        $this->confirmingCancel = false;
    }

    /* ------------------------------------------------------------ moving it */

    /** Choosing a new time: the day picked, and the time once chosen. */
    public bool $moving = false;

    public ?string $moveDate = null;

    public ?string $moveTime = null;

    public ?string $moved = null;

    public function startMove(): void
    {
        abort_unless($this->booking->canBeMovedBy(Auth::user()), 403);

        $this->moving = true;
        $this->confirmingCancel = false;
        $this->moveTime = null;
        $this->moveDate = collect($this->moveDays)->firstWhere('free', '>', 0)['date'] ?? null;
    }

    /** The next fortnight (within the shop's booking window), with how many times each day has free. */
    #[\Livewire\Attributes\Computed]
    public function moveDays(): array
    {
        $shop = $this->booking->shop;
        $today = \Carbon\CarbonImmutable::now($shop->timezone)->startOfDay();
        $days = [];

        foreach (range(0, min(13, $shop->max_advance_days)) as $i) {
            $date = $today->addDays($i);
            $days[] = ['date' => $date->format('Y-m-d'), 'label' => $date->format('D'), 'day' => $date->format('j'), 'month' => $date->format('M'), 'free' => count($this->freeOn($date->format('Y-m-d')))];
        }

        return $days;
    }

    /** @return string[] "H:i" times the same person is free for the same service and extras */
    private function freeOn(string $date): array
    {
        $b = $this->booking;

        return array_keys(app(\App\Services\AvailabilityService::class)->slots(
            $b->shop, $b->service, $date, $b->staff,
            ignoreBookingId: $b->id,
            extraMinutes: (int) $b->extras->sum('duration_minutes'),
        ));
    }

    #[\Livewire\Attributes\Computed]
    public function moveTimes(): array
    {
        return $this->moveDate ? $this->freeOn($this->moveDate) : [];
    }

    public function pickMoveDate(string $date): void
    {
        abort_unless(collect($this->moveDays)->contains('date', $date), 404);
        $this->moveDate = $date;
        $this->moveTime = null;
        unset($this->moveTimes);
    }

    public function move(BookingService $bookings): void
    {
        abort_unless($this->booking->canBeMovedBy(Auth::user()), 403);
        abort_unless($this->moveDate && in_array($this->moveTime, $this->moveTimes, true), 422);

        try {
            $bookings->moveForClient($this->booking, \Carbon\CarbonImmutable::parse($this->moveDate.' '.$this->moveTime, $this->booking->shop->timezone));
        } catch (\App\Exceptions\SlotUnavailableException $e) {
            unset($this->moveDays, $this->moveTimes);
            $this->moveTime = null;
            $this->addError('moveTime', $e->getMessage());

            return;
        }

        $this->booking->refresh();
        $this->moving = false;
        $this->moved = 'Moved to '.$this->booking->localStart()->format('l j F \a\t H:i').'. We\'ve emailed you the new time.';
    }

    /* ---------------------------------------------------------------- tips */

    /** Suggested tips: 10, 15 and 20% of the price, rounded to the nearest 50p, at least £1. */
    #[\Livewire\Attributes\Computed]
    public function tipOptions(): array
    {
        $price = max((int) $this->booking->price, 1000);

        return collect([10, 15, 20])->map(fn ($pc) => max(100, (int) (round($price * $pc / 100 / 50) * 50)))->unique()->values()->all();
    }

    public string $customTip = '';

    public function tip(?int $amount = null): void
    {
        abort_unless($this->booking->canBeTipped(), 403);

        if ($amount === null) {
            $this->validate(['customTip' => ['required', 'numeric', 'min:1', 'max:500']], [], ['customTip' => 'tip']);
            $amount = \App\Support\Money::toMinor($this->customTip);
        } else {
            abort_unless(in_array($amount, $this->tipOptions, true), 422);
        }

        $session = app(\App\Services\StripeService::class)->createTipCheckout($this->booking, $amount);
        $this->redirect($session->url);
    }
}; ?>

@php
    $shop = $booking->shop;
    $status = $booking->status;
    $holdExpired = $status === BookingStatus::PendingPayment && $booking->hold_expires_at?->isPast();
    $button = 'flex w-full items-center justify-center gap-2 rounded-(--site-radius) px-4 py-3 text-sm font-semibold transition';
    $primary = $button.' bg-(--brand) text-(--brand-fg) hover:opacity-90';
    $secondary = $button.' border border-(--site-border) bg-(--site-surface) hover:bg-(--site-alt)';
@endphp

<div class="mx-auto max-w-xl px-4 py-12 sm:py-16">
    @if (session('error'))
        <flux:callout variant="danger" icon="x-circle" class="mb-6" :heading="session('error')" />
    @endif
    @if ($moved || session('status'))
        <flux:callout variant="success" icon="check-circle" class="mb-6" :heading="$moved ?? session('status')" />
    @endif

    <div class="rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6 shadow-sm sm:p-8">
        <div class="text-center">
            @if ($status === BookingStatus::Confirmed)
                <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-(--brand) text-(--brand-fg)"><flux:icon.check class="size-7" /></div>
                <h1 class="site-heading mt-4 text-2xl font-bold">You're booked in!</h1>
                <p class="mt-1 text-(--site-muted)">A confirmation has been sent to {{ $booking->customer->email }}.</p>
            @elseif ($status === BookingStatus::PendingPayment && ! $holdExpired)
                <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-amber-100 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400"><flux:icon.credit-card class="size-7" /></div>
                <h1 class="site-heading mt-4 text-2xl font-bold">{{ $booking->card_required ? 'Card needed' : 'Deposit required' }}</h1>
                <p class="mt-1 text-(--site-muted)">We're holding this slot for you until {{ $booking->hold_expires_at->setTimezone($shop->timezone)->format('H:i') }}. {{ $booking->card_required ? 'Save a card to confirm. Nothing is taken now.' : 'Pay the deposit to confirm.' }}</p>
            @elseif ($status === BookingStatus::Cancelled || $holdExpired)
                <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-(--site-alt) text-(--site-muted)"><flux:icon.x-mark class="size-7" /></div>
                <h1 class="site-heading mt-4 text-2xl font-bold">Booking cancelled</h1>
                @if ($booking->cancellation_reason || $holdExpired)
                    <p class="mt-1 text-(--site-muted)">{{ $holdExpired ? ($booking->card_required ? 'Card not added in time' : 'Deposit not paid in time') : $booking->cancellation_reason }}</p>
                @endif
            @else
                <h1 class="site-heading text-2xl font-bold">{{ $status->label() }}</h1>
            @endif
        </div>

        <dl class="mt-6 space-y-3 border-t border-(--site-border) pt-6 text-sm">
            <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">When</dt><dd class="text-right font-medium">{{ $booking->localStart()->format('l j F Y') }}<br>{{ $booking->localStart()->format('H:i') }} – {{ $booking->localEnd()->format('H:i') }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">Service</dt><dd class="text-right">{{ $booking->serviceSummary() }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">With</dt><dd class="text-right">{{ $booking->staff->name }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">Price</dt><dd>{{ $booking->formattedPrice() }}</dd></div>
            @if ($booking->voucher_amount > 0)
                <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">Gift voucher</dt><dd>−{{ $shop->formatMoney($booking->voucher_amount) }}{{ $booking->isActive() ? '' : ' (put back on the voucher)' }}</dd></div>
            @endif
            @if ($booking->deposit_amount > 0)
                <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">Deposit</dt><dd>{{ $shop->formatMoney($booking->deposit_amount) }} {{ $booking->deposit_paid_at ? '(paid)' : '' }}</dd></div>
            @endif
            @if ($booking->hasCard())
                <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">Card saved</dt><dd>{{ $booking->cardLabel() }}</dd></div>
                @foreach ($booking->fees->whereIn('status', ['succeeded', 'refunded']) as $fee)
                    <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">{{ $fee->label() }}</dt><dd>{{ $fee->formattedAmount() }} {{ $fee->status === 'refunded' ? '(refunded)' : '(charged)' }}</dd></div>
                @endforeach
            @endif
            @if ($booking->package_amount > 0)
                <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">Package</dt><dd>−{{ $shop->formatMoney($booking->package_amount) }}</dd></div>
            @endif
            @if ($booking->membership_amount > 0)
                <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">Membership</dt><dd>−{{ $shop->formatMoney($booking->membership_amount) }}</dd></div>
            @endif
            @if ($booking->deposit_paid_at || $booking->voucher_amount > 0 || $booking->package_amount > 0 || $booking->membership_amount > 0)
                <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">To pay in shop</dt><dd>{{ $shop->formatMoney($booking->balanceDue()) }}</dd></div>
            @endif
            @if ($shop->fullAddress())
                <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">Where</dt><dd class="text-right"><a href="{{ $shop->mapsUrl() }}" target="_blank" rel="noopener" class="hover:underline">{{ $shop->fullAddress() }}</a></dd></div>
            @endif
            <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">Reference</dt><dd class="font-mono">{{ $booking->reference }}</dd></div>
        </dl>

        <div class="mt-6 flex flex-col gap-2">
            @if ($status === BookingStatus::PendingPayment && ! $holdExpired)
                <a href="{{ MainSite::route('booking.pay', $booking) }}" class="{{ $primary }}">{{ $booking->card_required ? 'Save a card' : 'Pay '.$shop->formatMoney($booking->deposit_amount).' deposit' }}</a>
            @endif

            @if ($status === BookingStatus::Confirmed && $booking->starts_at->isFuture())
                <div class="grid gap-2 sm:grid-cols-2">
                    <a href="{{ $booking->googleCalendarUrl() }}" target="_blank" rel="noopener" class="{{ $secondary }}"><flux:icon.calendar class="size-4" /> Google Calendar</a>
                    <a href="{{ $booking->calendarFileUrl() }}" class="{{ $secondary }}"><flux:icon.calendar-days class="size-4" /> Apple / Outlook</a>
                </div>
            @endif

            @if ($booking->canBeReviewed())
                <a href="{{ $booking->reviewUrl() }}" class="{{ $booking->review ? $secondary : $primary }}"><flux:icon.star class="size-4" /> {{ $booking->review ? 'Edit your review' : 'Rate your visit' }}</a>
            @endif

            @if ($booking->customerCanCancel() && ! $booking->belongsToUser(auth()->user()))
                <p class="text-center text-sm text-(--site-muted)">
                    @guest
                        To change or cancel, <a href="{{ $shop->loginUrl(parse_url($booking->manageUrl(), PHP_URL_PATH)) }}" class="font-medium text-(--site-text) underline">log in or create an account</a> with {{ $booking->customer->email ?: 'the email you booked with' }}.
                    @else
                        This booking was made with a different email to your account, so it can't be changed or cancelled from here.
                        @if ($shop->phone) Call <a href="tel:{{ $shop->phone }}" class="underline">{{ $shop->phone }}</a> to change it. @endif
                    @endguest
                </p>
            @elseif ($booking->canBeCancelledBy(auth()->user()))
                @if ($moving)
                    <div class="space-y-4 rounded-(--site-radius) border border-(--site-border) p-4">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="font-semibold">Choose a new time with {{ $booking->staff->name }}</h2>
                            <button type="button" wire:click="$set('moving', false)" class="text-sm text-(--site-muted) hover:text-(--site-text)">Keep this time</button>
                        </div>
                        <div class="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1">
                            @foreach ($this->moveDays as $day)
                                <button type="button" wire:click="pickMoveDate('{{ $day['date'] }}')" wire:key="md-{{ $day['date'] }}" @disabled($day['free'] === 0)
                                    aria-pressed="{{ $moveDate === $day['date'] ? 'true' : 'false' }}"
                                    class="flex w-14 shrink-0 flex-col items-center rounded-(--site-radius) border px-1 py-2 text-xs transition disabled:cursor-not-allowed disabled:opacity-40 {{ $moveDate === $day['date'] ? 'border-(--brand) bg-(--brand) text-(--brand-fg)' : 'border-(--site-border) hover:bg-(--site-alt)' }}">
                                    <span>{{ $day['label'] }}</span>
                                    <span class="text-base font-semibold">{{ $day['day'] }}</span>
                                    <span>{{ $day['month'] }}</span>
                                </button>
                            @endforeach
                        </div>
                        @if ($moveDate)
                            <div class="grid grid-cols-4 gap-1.5 sm:grid-cols-5">
                                @forelse ($this->moveTimes as $t)
                                    <button type="button" wire:click="$set('moveTime', '{{ $t }}')" wire:key="mt-{{ $t }}"
                                        aria-pressed="{{ $moveTime === $t ? 'true' : 'false' }}"
                                        class="rounded-(--site-radius) border px-2 py-2 text-sm tabular-nums transition {{ $moveTime === $t ? 'border-(--brand) bg-(--brand) text-(--brand-fg)' : 'border-(--site-border) hover:bg-(--site-alt)' }}">{{ $t }}</button>
                                @empty
                                    <p class="col-span-full text-sm text-(--site-muted)">No times free this day.</p>
                                @endforelse
                            </div>
                        @else
                            <p class="text-sm text-(--site-muted)">{{ $booking->staff->name }} has no times free in the next two weeks. @if ($shop->phone) Call <a href="tel:{{ $shop->phone }}" class="underline">{{ $shop->phone }}</a> to find another. @endif</p>
                        @endif
                        @error('moveTime') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                        @if ($moveTime)
                            <button type="button" wire:click="move" wire:loading.attr="disabled" class="{{ $primary }}">
                                Move to {{ \Carbon\Carbon::parse($moveDate)->format('D j M') }} at {{ $moveTime }}
                            </button>
                        @endif
                    </div>
                @elseif ($booking->canBeMovedBy(auth()->user()))
                    <button type="button" wire:click="startMove" class="{{ $secondary }}"><flux:icon.arrows-right-left class="size-4" /> Change time</button>
                @endif

                @if ($moving)
                @elseif ($confirmingCancel)
                    <div class="rounded-(--site-radius) border border-red-200 bg-red-50 p-4 text-sm text-red-900 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">
                        <p>Are you sure you want to cancel?{{ $booking->deposit_paid_at ? ' Your deposit will be refunded.' : '' }}</p>
                        <div class="mt-3 flex gap-2">
                            <flux:button size="sm" variant="danger" wire:click="cancel">Yes, cancel booking</flux:button>
                            <flux:button size="sm" variant="ghost" wire:click="$set('confirmingCancel', false)">Keep it</flux:button>
                        </div>
                    </div>
                @else
                    <button type="button" wire:click="$set('confirmingCancel', true)" class="{{ $button }} text-(--site-muted) hover:text-(--site-text)">Cancel booking</button>
                @endif
            @elseif ($booking->isActive() && $booking->starts_at->isFuture())
                <p class="text-center text-sm text-(--site-muted)">
                    Online cancellation closed {{ $shop->cancellation_notice_hours }} hours before the appointment.
                    @if ($shop->phone) Call <a href="tel:{{ $shop->phone }}" class="underline">{{ $shop->phone }}</a> to make changes. @endif
                </p>
            @endif

            @if ($booking->canBeTipped())
                <div class="space-y-3 rounded-(--site-radius) border border-(--site-border) p-4 text-center">
                    <p class="font-semibold">Leave {{ $booking->staff->name }} a tip?</p>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach ($this->tipOptions as $amount)
                            <button type="button" wire:click="tip({{ $amount }})" wire:loading.attr="disabled" class="{{ $secondary }}">{{ $shop->formatMoney($amount) }}</button>
                        @endforeach
                    </div>
                    <form wire:submit="tip" class="flex gap-2">
                        <input type="number" step="0.5" min="1" max="500" wire:model="customTip" placeholder="Other amount" aria-label="Other tip amount"
                            class="min-w-0 flex-1 rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) px-3 py-2 text-sm" />
                        <button type="submit" class="rounded-(--site-radius) bg-(--brand) px-4 py-2 text-sm font-semibold text-(--brand-fg)">Tip</button>
                    </form>
                    @error('customTip') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    <p class="text-xs text-(--site-muted)">Paid securely by card. It all goes to {{ $shop->name }}.</p>
                </div>
            @elseif ($booking->online_tip > 0)
                <p class="text-center text-sm text-(--site-muted)">Thank you for your {{ $shop->formatMoney($booking->online_tip) }} tip.</p>
            @endif

            @if (! $booking->isActive() || $booking->starts_at->isPast())
                <a href="{{ $booking->bookAgainUrl() }}" class="{{ $primary }}">Book {{ $booking->service?->name ?? 'again' }}{{ str_contains($booking->bookAgainUrl(), 'staff=') ? ' with '.$booking->staff->name : '' }} again</a>
            @endif
        </div>
    </div>

    <p class="mt-6 text-center text-sm text-(--site-muted)">
        @guest
            <a href="{{ $shop->loginUrl(parse_url($booking->manageUrl(), PHP_URL_PATH)) }}" class="font-medium text-(--site-text) hover:underline">Log in or create an account</a>
            to keep track of your bookings.
            <br class="mb-2">
        @endguest
        @auth
            <a href="{{ $shop->myBookingsUrl() }}" class="font-medium text-(--site-text) hover:underline">All my bookings</a> ·
        @endauth
        <a href="{{ $shop->bookingUrl() }}" class="hover:text-(--site-text)">← Back to {{ $shop->name }}</a>
    </p>
</div>
