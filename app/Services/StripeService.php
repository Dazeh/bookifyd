<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\GiftVoucher;
use App\Models\Shop;
use Stripe\Checkout\Session as CheckoutSession;
use Stripe\StripeClient;

/**
 * Deposits are taken with Stripe Checkout. When a shop has connected its own
 * Stripe account (Connect Express) the charge is made directly on that account
 * and the platform takes an optional application fee; otherwise the payment
 * goes to the platform account.
 */
class StripeService
{
    public function enabled(): bool
    {
        return filled(config('services.stripe.secret'));
    }

    public function client(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }

    /** Request options that route an API call to the shop's connected account. */
    public function accountOptions(Shop $shop): array
    {
        return $shop->stripe_account_id && $shop->stripe_charges_enabled
            ? ['stripe_account' => $shop->stripe_account_id]
            : [];
    }

    public function createDepositCheckout(Booking $booking): CheckoutSession
    {
        $booking->loadMissing('shop', 'service', 'extras', 'staff', 'customer');
        $shop = $booking->shop;
        $options = $this->accountOptions($shop);

        // Never take a client's money on the platform's own account.
        abort_unless($options, 409, "This business can't take card payments right now.");

        $paymentIntentData = [
            'description' => "Deposit {$booking->reference} – {$booking->serviceSummary()}",
            'metadata' => ['booking_id' => $booking->id, 'reference' => $booking->reference],
        ];

        $feePercent = (float) config('booking.platform_fee_percent');
        if ($options && $feePercent > 0) {
            $paymentIntentData['application_fee_amount'] = (int) round($booking->deposit_amount * $feePercent / 100);
        }

        $when = $booking->localStart()->format('D j M, H:i');

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'customer_email' => $booking->customer->email ?: null,
            'client_reference_id' => (string) $booking->id,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => $shop->currency,
                    'unit_amount' => $booking->deposit_amount,
                    'product_data' => [
                        'name' => "Deposit: {$booking->serviceSummary()}",
                        'description' => "{$shop->name} with {$booking->staff->name} on {$when}",
                    ],
                ],
            ]],
            'payment_intent_data' => $paymentIntentData,
            'metadata' => ['booking_id' => $booking->id],
            'expires_at' => now()->addMinutes(30)->getTimestamp(),
            'success_url' => route('booking.paid', $booking).'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $booking->manageUrl(),
        ], $options ?: null);

        $booking->update(['stripe_checkout_session_id' => $session->id]);

        return $session;
    }

    /** Stripe Checkout for a gift voucher, paid to the shop's own account like a deposit. */
    public function createVoucherCheckout(GiftVoucher $voucher): CheckoutSession
    {
        $shop = $voucher->shop;
        $options = $this->accountOptions($shop);
        abort_unless($options, 409, "This business can't take card payments right now.");

        $paymentIntentData = [
            'description' => "Gift voucher {$voucher->displayCode()}",
            'metadata' => ['gift_voucher_id' => $voucher->id],
        ];
        $feePercent = (float) config('booking.platform_fee_percent');
        if ($feePercent > 0) {
            $paymentIntentData['application_fee_amount'] = (int) round($voucher->amount * $feePercent / 100);
        }

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'customer_email' => $voucher->buyer_email,
            'client_reference_id' => 'voucher-'.$voucher->id,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => $voucher->currency,
                    'unit_amount' => $voucher->amount,
                    'product_data' => [
                        'name' => "{$shop->name} gift voucher",
                        'description' => $voucher->recipient_name ? "For {$voucher->recipient_name}" : 'Gift voucher',
                    ],
                ],
            ]],
            'payment_intent_data' => $paymentIntentData,
            'metadata' => ['gift_voucher_id' => $voucher->id],
            'expires_at' => now()->addMinutes(30)->getTimestamp(),
            'success_url' => \App\Support\MainSite::route('voucher.paid', $voucher).'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => \App\Services\GiftVouchers::buyUrl($shop, $voucher->amount),
        ], $options);

        $voucher->update(['stripe_checkout_session_id' => $session->id]);

        return $session;
    }

    public function retrieveShopCheckout(Shop $shop, string $sessionId): CheckoutSession
    {
        return $this->client()->checkout->sessions->retrieve($sessionId, [], $this->accountOptions($shop) ?: null);
    }

    public function refundVoucher(GiftVoucher $voucher): void
    {
        if (! $voucher->stripe_payment_intent_id) {
            return;
        }

        $this->client()->refunds->create(
            ['payment_intent' => $voucher->stripe_payment_intent_id, 'refund_application_fee' => true],
            $this->accountOptions($voucher->shop) ?: null,
        );
    }

    public function retrieveCheckout(Booking $booking, string $sessionId): CheckoutSession
    {
        return $this->client()->checkout->sessions->retrieve($sessionId, [], $this->accountOptions($booking->shop) ?: null);
    }

    public function refundDeposit(Booking $booking): void
    {
        if (! $booking->stripe_payment_intent_id || ! $booking->deposit_paid_at) {
            return;
        }

        $this->client()->refunds->create(
            ['payment_intent' => $booking->stripe_payment_intent_id, 'refund_application_fee' => true],
            $this->accountOptions($booking->shop) ?: null,
        );
    }

    /**
     * Start (or resume) Stripe Connect onboarding; returns the URL to send the owner to.
     *
     * The shop gets its own connected account (created with Accounts v2, which Stripe
     * requires for new platforms): the shop is the seller and pays Stripe's fees,
     * Stripe covers losses such as unpaid disputes, and the owner gets the simple
     * Express dashboard. Onboarding itself is Stripe-hosted.
     */
    public function connectOnboardingUrl(Shop $shop): string
    {
        $client = $this->client();

        if (! $shop->stripe_account_id) {
            $country = strtolower($shop->country ?: 'gb');

            $account = $client->v2->core->accounts->create([
                'contact_email' => $shop->email ?: $shop->owner->email,
                'display_name' => $shop->name,
                'dashboard' => 'express',
                'identity' => ['country' => $country],
                'configuration' => [
                    'merchant' => ['capabilities' => ['card_payments' => ['requested' => true]]],
                ],
                'defaults' => [
                    'currency' => strtolower($shop->currency ?: 'gbp'),
                    'locales' => [self::LOCALES[$country] ?? 'en-GB'],
                    'responsibilities' => ['fees_collector' => 'stripe', 'losses_collector' => 'stripe'],
                ],
                'metadata' => ['shop_id' => (string) $shop->id],
            ]);

            $shop->forceFill(['stripe_account_id' => $account->id])->save();
        }

        // v1 Account Links work for v2 accounts and give the familiar hosted onboarding.
        return $client->accountLinks->create([
            'account' => $shop->stripe_account_id,
            'refresh_url' => route('dashboard.stripe.connect'),
            'return_url' => route('dashboard.stripe.return'),
            'type' => 'account_onboarding',
        ])->url;
    }

    private const LOCALES = ['gb' => 'en-GB', 'ie' => 'en-IE', 'us' => 'en-US', 'ca' => 'en-CA', 'au' => 'en-AU', 'nz' => 'en-NZ'];

    public function refreshAccountStatus(Shop $shop): void
    {
        if (! $shop->stripe_account_id) {
            return;
        }

        $account = $this->client()->accounts->retrieve($shop->stripe_account_id);
        $shop->forceFill(['stripe_charges_enabled' => (bool) $account->charges_enabled])->save();
    }

    public function dashboardLoginUrl(Shop $shop): ?string
    {
        if (! $shop->stripe_account_id) {
            return null;
        }

        return $this->client()->accounts->createLoginLink($shop->stripe_account_id)->url;
    }
}
