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
            <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">Price</dt><dd>{{ $shop->formatMoney($booking->price) }}</dd></div>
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
            @if ($booking->deposit_paid_at || $booking->voucher_amount > 0)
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
                        To cancel, <a href="{{ $shop->loginUrl(parse_url($booking->manageUrl(), PHP_URL_PATH)) }}" class="font-medium text-(--site-text) underline">log in or create an account</a> with {{ $booking->customer->email ?: 'the email you booked with' }}.
                    @else
                        This booking was made with a different email to your account, so it can't be cancelled from here.
                        @if ($shop->phone) Call <a href="tel:{{ $shop->phone }}" class="underline">{{ $shop->phone }}</a> to change it. @endif
                    @endguest
                </p>
            @elseif ($booking->canBeCancelledBy(auth()->user()))
                @if ($confirmingCancel)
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

            @if (! $booking->isActive())
                <a href="{{ $shop->bookingUrl() }}#services" class="{{ $primary }}">Book again</a>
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
