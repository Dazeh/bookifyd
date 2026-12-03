<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\BookingService;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.public')] class extends Component {
    public Booking $booking;

    public bool $confirmingCancel = false;

    public function mount(Booking $booking): void
    {
        $this->booking = $booking->load('shop', 'service', 'staff', 'customer');
    }

    public function rendering($view): void
    {
        $view->title('Booking '.$this->booking->reference);
    }

    public function cancel(BookingService $bookings): void
    {
        abort_unless($this->booking->customerCanCancel(), 403);

        $bookings->cancel($this->booking, 'customer', 'Cancelled by customer online');
        $this->booking->refresh();
        $this->confirmingCancel = false;
    }

    public function googleCalendarUrl(): string
    {
        $b = $this->booking;

        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $b->service->name.' – '.$b->shop->name,
            'dates' => $b->starts_at->utc()->format('Ymd\THis\Z').'/'.$b->ends_at->utc()->format('Ymd\THis\Z'),
            'details' => 'Booking ref '.$b->reference.' with '.$b->staff->name.'. Manage: '.$b->manageUrl(),
            'location' => $b->shop->fullAddress(),
        ]);
    }
}; ?>

@php
    $shop = $booking->shop;
    $status = $booking->status;
    $holdExpired = $status === BookingStatus::PendingPayment && $booking->hold_expires_at?->isPast();
@endphp

<div class="mx-auto max-w-xl px-4 py-10">
    @if (session('error'))
        <flux:callout variant="danger" icon="x-circle" class="mb-6" :heading="session('error')" />
    @endif

    <div class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-800">
        <div class="text-center">
            @if ($status === BookingStatus::Confirmed)
                <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-green-100 text-green-600 dark:bg-green-500/10"><flux:icon.check class="size-7" /></div>
                <h1 class="mt-4 text-2xl font-bold">You're booked in!</h1>
                <p class="mt-1 text-zinc-500">A confirmation has been sent to {{ $booking->customer->email }}.</p>
            @elseif ($status === BookingStatus::PendingPayment && ! $holdExpired)
                <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-amber-100 text-amber-600 dark:bg-amber-500/10"><flux:icon.credit-card class="size-7" /></div>
                <h1 class="mt-4 text-2xl font-bold">Deposit required</h1>
                <p class="mt-1 text-zinc-500">We're holding this slot for you until {{ $booking->hold_expires_at->setTimezone($shop->timezone)->format('H:i') }}. Pay the deposit to confirm.</p>
            @elseif ($status === BookingStatus::Cancelled || $holdExpired)
                <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-700"><flux:icon.x-mark class="size-7" /></div>
                <h1 class="mt-4 text-2xl font-bold">Booking cancelled</h1>
                @if ($booking->cancellation_reason || $holdExpired)
                    <p class="mt-1 text-zinc-500">{{ $holdExpired ? 'Deposit not paid in time' : $booking->cancellation_reason }}</p>
                @endif
            @else
                <h1 class="text-2xl font-bold">{{ $status->label() }}</h1>
            @endif
        </div>

        <dl class="mt-6 space-y-3 border-t border-zinc-200 pt-6 text-sm dark:border-zinc-700">
            <div class="flex justify-between gap-4"><dt class="text-zinc-500">Where</dt><dd class="text-right"><a href="{{ $shop->bookingUrl() }}" class="font-medium hover:underline" wire:navigate>{{ $shop->name }}</a>@if ($shop->fullAddress())<br><span class="text-zinc-500">{{ $shop->fullAddress() }}</span>@endif</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-zinc-500">When</dt><dd class="text-right font-medium">{{ $booking->localStart()->format('l j F Y') }}<br>{{ $booking->localStart()->format('H:i') }} – {{ $booking->localEnd()->format('H:i') }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-zinc-500">Service</dt><dd>{{ $booking->service->name }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-zinc-500">With</dt><dd>{{ $booking->staff->name }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-zinc-500">Price</dt><dd>{{ $shop->formatMoney($booking->price) }}</dd></div>
            @if ($booking->deposit_amount > 0)
                <div class="flex justify-between gap-4"><dt class="text-zinc-500">Deposit</dt><dd>{{ $shop->formatMoney($booking->deposit_amount) }} {{ $booking->deposit_paid_at ? '(paid)' : '' }}</dd></div>
                @if ($booking->deposit_paid_at)
                    <div class="flex justify-between gap-4"><dt class="text-zinc-500">To pay in shop</dt><dd>{{ $shop->formatMoney($booking->balanceDue()) }}</dd></div>
                @endif
            @endif
            <div class="flex justify-between gap-4"><dt class="text-zinc-500">Reference</dt><dd class="font-mono">{{ $booking->reference }}</dd></div>
        </dl>

        <div class="mt-6 flex flex-col gap-2">
            @if ($status === BookingStatus::PendingPayment && ! $holdExpired)
                <flux:button variant="primary" :href="route('booking.pay', $booking)">Pay {{ $shop->formatMoney($booking->deposit_amount) }} deposit</flux:button>
            @endif

            @if ($status === BookingStatus::Confirmed)
                <flux:button icon="calendar" :href="$this->googleCalendarUrl()" target="_blank">Add to Google Calendar</flux:button>
            @endif

            @if ($booking->customerCanCancel())
                @if ($confirmingCancel)
                    <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm dark:border-red-900 dark:bg-red-950/40">
                        <p>Are you sure you want to cancel?{{ $booking->deposit_paid_at ? ' Your deposit will be refunded.' : '' }}</p>
                        <div class="mt-3 flex gap-2">
                            <flux:button size="sm" variant="danger" wire:click="cancel">Yes, cancel booking</flux:button>
                            <flux:button size="sm" variant="ghost" wire:click="$set('confirmingCancel', false)">Keep it</flux:button>
                        </div>
                    </div>
                @else
                    <flux:button variant="ghost" wire:click="$set('confirmingCancel', true)">Cancel booking</flux:button>
                @endif
            @elseif ($booking->isActive() && $booking->starts_at->isFuture())
                <p class="text-center text-sm text-zinc-500">
                    Online cancellation closed {{ $shop->cancellation_notice_hours }} hours before the appointment.
                    @if ($shop->phone) Call <a href="tel:{{ $shop->phone }}" class="underline">{{ $shop->phone }}</a> to make changes. @endif
                </p>
            @endif

            @if (! $booking->isActive())
                <flux:button :href="$shop->bookingUrl()" wire:navigate>Book again</flux:button>
            @endif
        </div>
    </div>
</div>
