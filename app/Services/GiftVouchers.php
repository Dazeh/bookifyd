<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\GiftVoucher;
use App\Models\GiftVoucherUse;
use App\Models\Shop;
use App\Models\User;
use App\Notifications\GiftVoucherIssued;
use App\Notifications\GiftVoucherSold;
use App\Support\Alerts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session as CheckoutSession;

/**
 * Gift vouchers: a shop sells them on its website, paid through its own Stripe account (like deposits),
 * and they're spent when booking online or marked off in the shop.
 *
 * The whole feature can be switched off for every shop (admin → Settings). While it's off nothing new
 * is sold and vouchers can't be used when booking online, but vouchers already sold can still be
 * looked up and marked off in the shop's dashboard: they've been paid for.
 */
class GiftVouchers
{
    /** Offered until the shop chooses its own, in minor units. */
    public const DEFAULT_AMOUNTS = [2500, 5000, 10000];

    public const MAX_AMOUNTS = 6;

    /** How long a voucher lasts, in months. */
    public const MONTHS = [12 => '12 months', 18 => '18 months', 24 => '2 years', 36 => '3 years'];

    public function __construct(private StripeService $stripe) {}

    /** The platform has vouchers switched on (admin → Settings). */
    public static function enabled(): bool
    {
        return (bool) config('platform.vouchers');
    }

    /** This shop sells vouchers on its website right now. */
    public static function sellsOnline(Shop $shop): bool
    {
        return static::enabled() && $shop->vouchers_enabled && $shop->canTakePayments() && ! $shop->is_demo;
    }

    /** Why this shop isn't selling vouchers online, in words for its owner (null when it is). */
    public static function whyNotSelling(Shop $shop): ?string
    {
        return match (true) {
            ! static::enabled() => 'Selling gift vouchers is switched off for every shop right now.',
            $shop->is_demo => "This is a demo shop, so it can't sell vouchers.",
            ! filled(config('services.stripe.secret')) || ! $shop->stripe_account_id => 'Connect Stripe first: vouchers are paid into your own Stripe account.',
            ! $shop->stripe_charges_enabled => "Stripe is still checking your account, so it can't take payments yet. Open Settings → Payments to see what Stripe needs.",
            ! $shop->vouchers_enabled => 'Switch on "Sell gift vouchers on my website" below.',
            default => null,
        };
    }

    /** Clients can type a voucher code when booking online with this shop. */
    public static function redeemableOnline(Shop $shop): bool
    {
        return static::enabled() && $shop->giftVouchers()->where('status', GiftVoucher::ACTIVE)->exists();
    }

    /** The amounts this shop offers, in minor units, smallest first. */
    public static function amounts(Shop $shop): array
    {
        $amounts = array_values(array_unique(array_filter(array_map('intval', (array) ($shop->voucher_amounts ?: self::DEFAULT_AMOUNTS)), fn ($a) => $a >= 100)));
        sort($amounts);

        return array_slice($amounts, 0, self::MAX_AMOUNTS);
    }

    /** Where to buy one: the shop's own website. */
    public static function buyUrl(Shop $shop, ?int $amount = null): string
    {
        $query = $amount ? ['amount' => $amount] : [];

        return config('booking.shop_domain')
            ? route('shop.vouchers', ['shop' => $shop->slug] + $query)
            : route('shop.vouchers.main', ['shop' => $shop->slug] + $query);
    }

    /**
     * Save the voucher (not paid yet) and open Stripe Checkout for it on the shop's own account.
     *
     * @param  array{amount: int, buyer_name: string, buyer_email: string, recipient_name: ?string, recipient_email: ?string, message: ?string}  $details
     */
    public function startPurchase(Shop $shop, array $details): CheckoutSession
    {
        abort_unless(static::sellsOnline($shop), 404);
        abort_unless(in_array($details['amount'], static::amounts($shop), true), 422);

        $voucher = $shop->giftVouchers()->create([
            'amount' => $details['amount'],
            'balance' => $details['amount'],
            'currency' => $shop->currency ?: 'gbp',
            'buyer_name' => $details['buyer_name'],
            'buyer_email' => $details['buyer_email'],
            'recipient_name' => $details['recipient_name'] ?: null,
            'recipient_email' => $details['recipient_email'] ?: null,
            'message' => $details['message'] ?: null,
            'status' => GiftVoucher::PENDING,
        ]);

        return $this->stripe->createVoucherCheckout($voucher);
    }

    /**
     * Paid: make it spendable, start the clock on it and email it. Safe to call twice (return page and webhook).
     */
    public function activate(GiftVoucher $voucher, ?string $paymentIntentId): void
    {
        $activated = DB::transaction(function () use ($voucher, $paymentIntentId) {
            $voucher = GiftVoucher::whereKey($voucher->id)->lockForUpdate()->first();
            if ($voucher->status !== GiftVoucher::PENDING) {
                return false;
            }

            $voucher->update([
                'status' => GiftVoucher::ACTIVE,
                'stripe_payment_intent_id' => $paymentIntentId,
                'paid_at' => now(),
                'expires_at' => now()->addMonthsNoOverflow(max(1, (int) $voucher->shop->voucher_months))->endOfDay(),
            ]);

            return true;
        });

        if (! $activated) {
            return;
        }

        $voucher->refresh()->loadMissing('shop');
        $shop = $voucher->shop;

        // To the recipient if the buyer gave their email, with a copy to the buyer; otherwise just to the buyer.
        Notification::route('mail', $voucher->buyer_email)->notify(new GiftVoucherIssued($voucher, forBuyer: true));
        if ($voucher->recipient_email) {
            Notification::route('mail', $voucher->recipient_email)->notify(new GiftVoucherIssued($voucher, forBuyer: false));
        }

        if ($to = $shop->email ?: $shop->owner?->email) {
            Notification::route('mail', $to)->notify(new GiftVoucherSold($voucher));
        }
        Alerts::forShop($shop, 'Gift voucher sold: '.$shop->formatMoney($voucher->amount), 'Bought by '.$voucher->buyer_name.($voucher->recipient_name ? ' for '.$voucher->recipient_name : '').'.',
            \App\Support\MainSite::route('dashboard.vouchers', ['voucher' => $voucher->code]), 'gift');
    }

    /** Checkout closed without paying: the voucher never existed. */
    public function abandon(GiftVoucher $voucher): void
    {
        GiftVoucher::whereKey($voucher->id)->where('status', GiftVoucher::PENDING)->delete();
    }

    /**
     * Take money off a voucher (in the shop, or for a booking). Returns the amount taken, which is
     * at most what's left on it.
     *
     * @throws ValidationException when the voucher can't be used
     */
    public function spend(GiftVoucher $voucher, int $amount, ?Booking $booking = null, ?User $by = null, ?string $note = null, string $field = 'code'): int
    {
        return DB::transaction(function () use ($voucher, $amount, $booking, $by, $note, $field) {
            $voucher = GiftVoucher::whereKey($voucher->id)->lockForUpdate()->first();
            if ($problem = $voucher->problem()) {
                throw ValidationException::withMessages([$field => $problem]);
            }

            $take = min($amount, $voucher->balance);
            if ($take <= 0) {
                throw ValidationException::withMessages([$field => 'Enter an amount to take off.']);
            }

            $voucher->decrement('balance', $take);
            $voucher->uses()->create(['booking_id' => $booking?->id, 'user_id' => $by?->id, 'amount' => $take, 'note' => $note]);

            return $take;
        });
    }

    /** A booking paid partly by voucher was cancelled: put the money back on it (once). */
    public function restoreFor(Booking $booking): void
    {
        if (! $booking->gift_voucher_id || $booking->voucher_amount <= 0) {
            return;
        }

        DB::transaction(function () use ($booking) {
            $voucher = GiftVoucher::whereKey($booking->gift_voucher_id)->lockForUpdate()->first();
            if (! $voucher || GiftVoucherUse::where('booking_id', $booking->id)->where('amount', '<', 0)->exists()) {
                return;
            }

            $voucher->increment('balance', $booking->voucher_amount);
            $voucher->uses()->create(['booking_id' => $booking->id, 'amount' => -$booking->voucher_amount, 'note' => 'Booking cancelled: put back on the voucher']);
        });
    }

    /** Refund an unused voucher in full through Stripe. */
    public function refund(GiftVoucher $voucher, ?User $by = null): void
    {
        DB::transaction(function () use ($voucher, $by) {
            $voucher = GiftVoucher::whereKey($voucher->id)->lockForUpdate()->first();
            abort_unless($voucher->isUnused(), 422, 'Only a voucher that hasn\'t been used can be refunded.');

            $this->stripe->refundVoucher($voucher);

            $voucher->update(['status' => GiftVoucher::REFUNDED, 'balance' => 0, 'refunded_at' => now()]);
            $voucher->uses()->create(['user_id' => $by?->id, 'amount' => $voucher->amount, 'note' => 'Refunded to the buyer']);
        });
    }
}
