<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingFee;
use App\Models\Shop;
use App\Models\User;
use App\Notifications\BookingFeeCharged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\CardException;
use Throwable;

/**
 * "Save card only" bookings: the client saves a card when they book and nothing is taken.
 * If they don't turn up, cancel late or arrive late, the shop can charge the fee it set in
 * Settings, one click and a confirmation per fee. Nothing is ever charged automatically.
 */
class BookingFees
{
    public function __construct(private StripeService $stripe) {}

    /** What clients are told when they book, from the shop's fee settings. */
    public static function policySentence(Shop $shop): string
    {
        $terms = $shop->feeTerms();
        $parts = array_filter([
            isset($terms['no_show']) ? "{$terms['no_show']} if you don't turn up" : null,
            isset($terms['late_cancel']) ? "{$terms['late_cancel']} if you cancel with less than ".\App\Support\ShopSite::hoursPhrase((int) $shop->cancellation_notice_hours).' notice' : null,
            isset($terms['late_arrival']) ? "{$terms['late_arrival']} if you arrive late" : null,
        ]);

        if ($parts === []) {
            return 'You save a card when you book online. Nothing is taken now.';
        }

        $last = array_pop($parts);
        $list = $parts ? implode(', ', $parts).' or '.$last : $last;

        return "You save a card when you book online. Nothing is taken now: the card is only charged a fee of {$list}.";
    }

    /**
     * Fees the shop could charge on this booking right now: type => amount (minor units).
     *
     * @return array<string, int>
     */
    public function available(Booking $booking): array
    {
        $shop = $booking->shop;

        if (! $booking->hasCard() || ! $shop->canTakePayments()) {
            return [];
        }

        $charged = $booking->fees->where('status', 'succeeded')->pluck('type')->all();
        $fees = [];

        foreach (array_keys(BookingFee::TYPES) as $type) {
            if (in_array($type, $charged, true) || ! $this->applies($booking, $type)) {
                continue;
            }

            if ($amount = $shop->feeFor($type, $booking->price)) {
                $fees[$type] = $amount;
            }
        }

        return $fees;
    }

    /** Whether a fee fits what happened to the booking. */
    private function applies(Booking $booking, string $type): bool
    {
        return match ($type) {
            'no_show' => $booking->status === BookingStatus::NoShow,
            // Cancelled inside the notice period, by the client or by the shop on their behalf (not by the system).
            'late_cancel' => $booking->status === BookingStatus::Cancelled
                && $booking->cancelled_by !== 'system'
                && $booking->cancelled_at
                && $booking->cancelled_at->gt($booking->starts_at->copy()->subHours((int) $booking->shop->cancellation_notice_hours)),
            'late_arrival' => in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Completed], true)
                && $booking->starts_at->isPast(),
            default => false,
        };
    }

    /**
     * Charge a fee to the client's saved card. Returns the fee record: 'succeeded', or 'failed'
     * with the reason in plain words (declined, or the bank wants the client to confirm it).
     */
    public function charge(Booking $booking, string $type, ?User $by = null): BookingFee
    {
        return DB::transaction(function () use ($booking, $type, $by) {
            // One at a time per booking, so a double click can't charge twice.
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->first();
            $booking->load('shop', 'fees', 'customer');

            $amount = $this->available($booking)[$type] ?? abort(409, 'That fee can\'t be charged on this booking.');
            $attempt = $booking->fees->where('type', $type)->count() + 1;

            $fee = $booking->fees()->create([
                'type' => $type,
                'amount' => $amount,
                'currency' => $booking->shop->currency,
                'status' => 'failed',
                'user_id' => $by?->id,
            ]);

            try {
                $intent = $this->stripe->chargeSavedCard($booking, $amount, BookingFee::TYPES[$type], "fee-{$booking->id}-{$type}-{$attempt}");

                $fee->update([
                    'status' => $intent->status === 'succeeded' ? 'succeeded' : 'failed',
                    'stripe_payment_intent_id' => $intent->id,
                    'failure' => $intent->status === 'succeeded' ? null : 'The payment didn\'t go through. Ask the client to pay in the shop.',
                ]);
            } catch (CardException $e) {
                $fee->update([
                    'stripe_payment_intent_id' => $e->getError()?->payment_intent?->id,
                    'failure' => $e->getStripeCode() === 'authentication_required'
                        ? 'The client\'s bank wants them to approve this payment themselves, so it can\'t be charged without them. Ask them to pay in the shop.'
                        : 'The card was declined'.($e->getError()?->message ? ': '.rtrim($e->getError()->message, '.') : '').'.',
                ]);
            } catch (Throwable $e) {
                Log::error('Booking fee charge failed', ['booking' => $booking->id, 'type' => $type, 'error' => $e->getMessage()]);
                $fee->update(['failure' => 'We couldn\'t reach the card company. Nothing was charged: try again in a moment.']);
            }

            if ($fee->status === 'succeeded' && $booking->customer->email) {
                $booking->customer->notify(new BookingFeeCharged($fee));
            }

            return $fee;
        });
    }

    /** Give a charged fee back in full. */
    public function refund(BookingFee $fee): void
    {
        abort_unless($fee->status === 'succeeded' && $fee->stripe_payment_intent_id, 409);

        $this->stripe->refundPayment($fee->booking->shop, $fee->stripe_payment_intent_id);
        $fee->update(['status' => 'refunded', 'refunded_at' => now()]);
    }
}
