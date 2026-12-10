<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Exceptions\SlotUnavailableException;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Shop;
use App\Models\Staff;
use App\Models\User;
use App\Notifications\BookingCancelled;
use App\Notifications\BookingConfirmed;
use App\Notifications\NewBookingForShop;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

class BookingService
{
    public function __construct(
        private AvailabilityService $availability,
        private StripeService $stripe,
    ) {}

    /**
     * Create a booking.
     *
     * @param  CarbonImmutable  $localStart  start time in the shop's timezone
     * @param  array{name:string,email?:?string,phone?:?string}  $customerData
     * @param  bool  $force  staff override: skip the availability check (dashboard only)
     * @param  iterable<Service>  $extras  add-ons the shop suggests with $service, done straight after it
     * @param  bool  $textReminder  false: the client unticked "Text me a reminder"
     * @param  iterable<\Illuminate\Http\UploadedFile>  $photos  the client's photos, if the shop allows them (online only)
     *
     * @throws SlotUnavailableException
     */
    public function book(
        Shop $shop,
        Service $service,
        ?Staff $staff,
        CarbonImmutable $localStart,
        array $customerData,
        ?User $user = null,
        string $source = 'online',
        bool $force = false,
        ?string $notes = null,
        iterable $extras = [],
        bool $textReminder = true,
        iterable $photos = [],
        ?\App\Models\GiftVoucher $voucher = null,
    ): Booking {
        abort_unless($service->shop_id === $shop->id, 404);
        abort_if($staff && $staff->shop_id !== $shop->id, 404);
        abort_if($voucher && $voucher->shop_id !== $shop->id, 404);

        // Only extras this shop offers with this service.
        $extras = collect($extras)->unique('id')->values();
        $offered = $extras->isEmpty() ? collect() : $service->addOns()->active()->pluck('services.id');
        abort_unless($extras->every(fn (Service $e) => $e->shop_id === $shop->id && $offered->contains($e->id)), 422);

        $localStart = $localStart->setTimezone($shop->timezone);
        $online = $source === 'online';

        $booking = DB::transaction(function () use ($shop, $service, $staff, $localStart, $customerData, $user, $source, $force, $notes, $online, $extras, $textReminder, $voucher) {
            // Serialise concurrent bookings for this shop's diary.
            Shop::whereKey($shop->id)->lockForUpdate()->first();

            if ($force) {
                $staff ??= throw new SlotUnavailableException('Choose a team member.');
            } else {
                $free = $this->availability->slots($shop, $service, $localStart, $staff, enforceBookingWindow: $online, extras: $extras)[$localStart->format('H:i')] ?? [];

                if ($free === []) {
                    throw new SlotUnavailableException;
                }

                $staff ??= $this->pickStaff($shop, $free, $localStart);
            }

            $customer = $this->resolveCustomer($shop, $customerData, $user);
            $price = $service->price + $extras->sum('price');
            $minutes = $service->duration_minutes + $extras->sum('duration_minutes');
            // Some shops only ask clients who've missed appointments before (see Shop::asksDepositFrom).
            $deposit = $online && $shop->asksDepositFrom($customer) ? $shop->depositForPrice($price) : 0;
            // "Save card only": nothing taken, but the booking waits for a card, like a deposit (see BookingFees).
            $card = $online && $shop->takesCards() && $shop->asksDepositFrom($customer);
            $waits = $deposit > 0 || $card;
            $startUtc = $localStart->utc();

            $booking = Booking::create([
                'shop_id' => $shop->id,
                'customer_id' => $customer->id,
                'staff_id' => $staff->id,
                'service_id' => $service->id,
                'starts_at' => $startUtc,
                'ends_at' => $startUtc->addMinutes($minutes),
                'buffer_minutes' => max($service->buffer_minutes, (int) $extras->max('buffer_minutes')),
                'status' => $waits ? BookingStatus::PendingPayment : BookingStatus::Confirmed,
                'source' => $source,
                'price' => $price,
                'deposit_amount' => $deposit,
                'card_required' => $card,
                'hold_expires_at' => $waits ? now()->addMinutes(config('booking.payment_hold_minutes') + 1) : null,
                'customer_notes' => $online ? $notes : null,
                'internal_notes' => $online ? null : $notes,
                'text_reminder' => $textReminder,
            ]);

            // A gift voucher pays first; a deposit is only taken for what it doesn't cover.
            if ($voucher) {
                $paid = app(\App\Services\GiftVouchers::class)->spend($voucher, $price, $booking, note: 'Booking '.$booking->reference, field: 'voucherCode');
                $deposit = max(0, $deposit - $paid);
                $booking->update([
                    'gift_voucher_id' => $voucher->id,
                    'voucher_amount' => $paid,
                    'deposit_amount' => $deposit,
                    'status' => $deposit > 0 || $card ? BookingStatus::PendingPayment : BookingStatus::Confirmed,
                    'hold_expires_at' => $deposit > 0 || $card ? $booking->hold_expires_at : null,
                ]);
            }

            foreach ($extras as $extra) {
                $booking->extras()->create([
                    'service_id' => $extra->id,
                    'name' => $extra->name,
                    'price' => $extra->price,
                    'duration_minutes' => $extra->duration_minutes,
                ]);
            }

            return $booking;
        });

        // Saved once the booking is certain, so a slot that's just gone doesn't leave files behind.
        if ($online && $shop->booking_photos) {
            \App\Support\BookingPhotos::attach($booking, $photos);
        }

        if ($booking->status === BookingStatus::Confirmed) {
            $this->sendConfirmations($booking);
        }

        return $booking;
    }

    /** Move a booking to a new time and/or staff member. */
    public function reschedule(Booking $booking, CarbonImmutable $localStart, ?Staff $staff = null, bool $force = false): Booking
    {
        $shop = $booking->shop;
        $staff ??= $booking->staff;
        $localStart = $localStart->setTimezone($shop->timezone);
        $wasAt = CarbonImmutable::instance($booking->starts_at);

        DB::transaction(function () use ($booking, $shop, $staff, $localStart, $force) {
            Shop::whereKey($shop->id)->lockForUpdate()->first();

            $extraMinutes = (int) $booking->extras()->sum('duration_minutes');

            if (! $force && ! $this->availability->isAvailable($shop, $booking->service, $staff, $localStart, $booking->id, enforceBookingWindow: false, extraMinutes: $extraMinutes)) {
                throw new SlotUnavailableException;
            }

            $startUtc = $localStart->utc();
            $booking->update([
                'staff_id' => $staff->id,
                'starts_at' => $startUtc,
                'ends_at' => $startUtc->addMinutes($booking->service->duration_minutes + $extraMinutes),
                'reminder_sent_at' => null,
            ]);
        });

        // Moving it to another day frees a time on the day it was.
        if ($wasAt->setTimezone($shop->timezone)->format('Y-m-d') !== $localStart->format('Y-m-d')) {
            $this->tellWaitlist($shop, $wasAt);
        }

        return $booking->refresh();
    }

    /** Mark a deposit as paid (from the Stripe return page or webhook). Safe to call twice. */
    public function confirmDeposit(Booking $booking, ?string $paymentIntentId): void
    {
        $confirmed = DB::transaction(function () use ($booking, $paymentIntentId) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->first();

            if ($booking->deposit_paid_at) {
                return false;
            }

            $wasCancelled = $booking->status === BookingStatus::Cancelled;

            $booking->update([
                'deposit_paid_at' => now(),
                'stripe_payment_intent_id' => $paymentIntentId,
                'hold_expires_at' => null,
                // A late payment for an expired hold is recorded but not reinstated; staff can review it.
                'status' => $wasCancelled ? BookingStatus::Cancelled : BookingStatus::Confirmed,
                'internal_notes' => $wasCancelled
                    ? trim($booking->internal_notes."\nDeposit paid after the hold expired – refund or rebook.")
                    : $booking->internal_notes,
            ]);

            return ! $wasCancelled;
        });

        if ($confirmed) {
            $this->sendConfirmations($booking->refresh());
        }
    }

    /**
     * A "Save card only" booking's card is saved (from the Stripe return page or webhook). Safe to call twice.
     *
     * @param  array{customer: string, payment_method: string, brand: ?string, last4: ?string}  $card
     */
    public function confirmCard(Booking $booking, array $card): void
    {
        $confirmed = DB::transaction(function () use ($booking, $card) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->first();

            if ($booking->card_saved_at) {
                return false;
            }

            $wasCancelled = $booking->status === BookingStatus::Cancelled;

            $booking->update([
                'stripe_customer_id' => $card['customer'],
                'stripe_payment_method_id' => $card['payment_method'],
                'card_brand' => $card['brand'],
                'card_last4' => $card['last4'],
                'card_saved_at' => now(),
                'hold_expires_at' => null,
                // Saved after the hold ran out: the slot's gone, so it stays cancelled (nothing was charged).
                'status' => $wasCancelled ? BookingStatus::Cancelled : BookingStatus::Confirmed,
            ]);

            return ! $wasCancelled;
        });

        if ($confirmed) {
            $this->sendConfirmations($booking->refresh());
        }
    }

    public function cancel(Booking $booking, string $by, ?string $reason = null, bool $refund = true): void
    {
        if (! $booking->isActive()) {
            return;
        }

        $booking->update([
            'status' => BookingStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => $by,
            'cancellation_reason' => $reason,
            'hold_expires_at' => null,
        ]);

        // Whatever a gift voucher paid goes back on it.
        app(\App\Services\GiftVouchers::class)->restoreFor($booking);

        if ($refund && $booking->deposit_paid_at && $this->stripe->enabled()) {
            try {
                $this->stripe->refundDeposit($booking);
                $booking->update(['internal_notes' => trim($booking->internal_notes."\nDeposit refunded on cancellation.")]);
            } catch (Throwable $e) {
                Log::error('Deposit refund failed', ['booking' => $booking->id, 'error' => $e->getMessage()]);
                $booking->update(['internal_notes' => trim($booking->internal_notes."\nAutomatic refund failed – refund manually in Stripe.")]);
            }
        }

        if ($by !== 'system' && $booking->customer->email) {
            $booking->customer->notify(new BookingCancelled($booking));
        }

        if ($booking->starts_at->isFuture()) {
            $this->tellWaitlist($booking->shop, CarbonImmutable::instance($booking->starts_at));
        }

        if ($by === 'customer') {
            $this->notifyShop($booking, new BookingCancelled($booking, forShop: true));
            $this->alertShop($booking, 'Cancelled: '.$booking->customer->name, 'x-circle');
        }
    }

    public function setStatus(Booking $booking, BookingStatus $status): void
    {
        if ($status === BookingStatus::Cancelled) {
            $this->cancel($booking, 'shop');

            return;
        }

        $booking->update(['status' => $status]);
    }

    /** Release slots whose deposit was never paid. */
    public function expireUnpaidHolds(): int
    {
        $expired = Booking::where('status', BookingStatus::PendingPayment)
            ->where('hold_expires_at', '<', now())
            ->get();

        foreach ($expired as $booking) {
            $this->cancel($booking, 'system', $booking->card_required ? 'Card not added in time' : 'Deposit not paid in time', refund: false);
        }

        return $expired->count();
    }

    private function resolveCustomer(Shop $shop, array $data, ?User $user): Customer
    {
        $email = isset($data['email']) && $data['email'] !== '' ? strtolower(trim($data['email'])) : null;

        $customer = $email
            ? Customer::firstOrNew(['shop_id' => $shop->id, 'email' => $email])
            : new Customer;

        $customer->shop_id = $shop->id;
        $customer->name = $data['name'];
        $customer->phone = ($data['phone'] ?? null) ?: $customer->phone;
        // Only attach the booking history to an account with the same email, so a signed-in
        // user can't pull someone else's bookings into their account by typing their email.
        if ($user && $email === strtolower($user->email)) {
            $customer->user_id ??= $user->id;
        }
        $customer->save();

        return $customer;
    }

    /** When "any staff" was chosen, give the booking to whoever is least busy that day. */
    private function pickStaff(Shop $shop, array $freeStaffIds, CarbonImmutable $localStart): Staff
    {
        $day = $localStart->startOfDay();

        $load = Booking::where('shop_id', $shop->id)
            ->whereIn('staff_id', $freeStaffIds)
            ->blocking()
            ->whereBetween('starts_at', [$day->utc(), $day->endOfDay()->utc()])
            ->selectRaw('staff_id, count(*) as total')
            ->groupBy('staff_id')
            ->pluck('total', 'staff_id');

        $staffId = collect($freeStaffIds)->sortBy(fn ($id) => $load[$id] ?? 0)->first();

        return Staff::findOrFail($staffId);
    }

    private function sendConfirmations(Booking $booking): void
    {
        $booking->loadMissing('customer', 'shop', 'staff', 'service');

        if ($booking->customer->email) {
            $booking->customer->notify(new BookingConfirmed($booking));
        }

        if ($booking->source === 'online') {
            $this->notifyShop($booking, new NewBookingForShop($booking));
            $this->alertShop($booking, 'New booking: '.$booking->customer->name, 'calendar-days');
        }
    }

    /** Never let a waitlist problem stop a cancellation or a move. */
    private function tellWaitlist(Shop $shop, CarbonImmutable $when): void
    {
        try {
            app(Waitlist::class)->slotFreed($shop, $when);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** A line under the bell in the dashboard. */
    private function alertShop(Booking $booking, string $title, string $icon): void
    {
        $booking->loadMissing('shop', 'service', 'staff');
        \App\Support\Alerts::forShop(
            $booking->shop, $title,
            $booking->service->name.' with '.$booking->staff->name.', '.$booking->localStart()->format('D j M, H:i'),
            route('dashboard.calendar', ['booking' => $booking->id]), $icon, $booking->staff,
        );
    }

    private function notifyShop(Booking $booking, $notification): void
    {
        $emails = collect([$booking->shop->email ?: $booking->shop->owner->email, $booking->staff->user?->email ?? $booking->staff->email])
            ->filter()
            ->unique();

        foreach ($emails as $email) {
            Notification::route('mail', $email)->notify($notification);
        }
    }
}
