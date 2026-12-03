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
    ): Booking {
        abort_unless($service->shop_id === $shop->id, 404);
        abort_if($staff && $staff->shop_id !== $shop->id, 404);

        $localStart = $localStart->setTimezone($shop->timezone);
        $online = $source === 'online';

        $booking = DB::transaction(function () use ($shop, $service, $staff, $localStart, $customerData, $user, $source, $force, $notes, $online) {
            // Serialise concurrent bookings for this shop's diary.
            Shop::whereKey($shop->id)->lockForUpdate()->first();

            if ($force) {
                $staff ??= throw new SlotUnavailableException('Choose a team member.');
            } else {
                $free = $this->availability->slots($shop, $service, $localStart, $staff, enforceBookingWindow: $online)[$localStart->format('H:i')] ?? [];

                if ($free === []) {
                    throw new SlotUnavailableException;
                }

                $staff ??= $this->pickStaff($shop, $free, $localStart);
            }

            $customer = $this->resolveCustomer($shop, $customerData, $user);
            $deposit = $online ? $shop->depositFor($service) : 0;
            $startUtc = $localStart->utc();

            return Booking::create([
                'shop_id' => $shop->id,
                'customer_id' => $customer->id,
                'staff_id' => $staff->id,
                'service_id' => $service->id,
                'starts_at' => $startUtc,
                'ends_at' => $startUtc->addMinutes($service->duration_minutes),
                'buffer_minutes' => $service->buffer_minutes,
                'status' => $deposit > 0 ? BookingStatus::PendingPayment : BookingStatus::Confirmed,
                'source' => $source,
                'price' => $service->price,
                'deposit_amount' => $deposit,
                'hold_expires_at' => $deposit > 0 ? now()->addMinutes(config('booking.payment_hold_minutes') + 1) : null,
                'customer_notes' => $online ? $notes : null,
                'internal_notes' => $online ? null : $notes,
            ]);
        });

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

        DB::transaction(function () use ($booking, $shop, $staff, $localStart, $force) {
            Shop::whereKey($shop->id)->lockForUpdate()->first();

            if (! $force && ! $this->availability->isAvailable($shop, $booking->service, $staff, $localStart, $booking->id, enforceBookingWindow: false)) {
                throw new SlotUnavailableException;
            }

            $startUtc = $localStart->utc();
            $booking->update([
                'staff_id' => $staff->id,
                'starts_at' => $startUtc,
                'ends_at' => $startUtc->addMinutes($booking->service->duration_minutes),
                'reminder_sent_at' => null,
            ]);
        });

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

        if ($by === 'customer') {
            $this->notifyShop($booking, new BookingCancelled($booking, forShop: true));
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
            $this->cancel($booking, 'system', 'Deposit not paid in time', refund: false);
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
        $customer->user_id ??= $user?->id;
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
        }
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
