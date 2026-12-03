<?php

namespace App\Services;

use App\Models\Booking;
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
        $booking->loadMissing('shop', 'service', 'staff', 'customer');
        $shop = $booking->shop;
        $options = $this->accountOptions($shop);

        $paymentIntentData = [
            'description' => "Deposit {$booking->reference} – {$booking->service->name}",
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
                        'name' => "Deposit: {$booking->service->name}",
                        'description' => "{$shop->name} with {$booking->staff->name} on {$when}",
                    ],
                ],
            ]],
            'payment_intent_data' => $paymentIntentData,
            'metadata' => ['booking_id' => $booking->id],
            'expires_at' => now()->addMinutes(30)->getTimestamp(),
            'success_url' => route('booking.paid', $booking).'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('booking.show', $booking),
        ], $options ?: null);

        $booking->update(['stripe_checkout_session_id' => $session->id]);

        return $session;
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

    /** Start (or resume) Stripe Connect Express onboarding; returns the URL to send the owner to. */
    public function connectOnboardingUrl(Shop $shop): string
    {
        $client = $this->client();

        if (! $shop->stripe_account_id) {
            $account = $client->accounts->create([
                'type' => 'express',
                'country' => $shop->country,
                'email' => $shop->email ?: $shop->owner->email,
                'business_profile' => ['name' => $shop->name, 'url' => $shop->bookingUrl()],
                'capabilities' => ['card_payments' => ['requested' => true], 'transfers' => ['requested' => true]],
            ]);

            $shop->forceFill(['stripe_account_id' => $account->id])->save();
        }

        return $client->accountLinks->create([
            'account' => $shop->stripe_account_id,
            'refresh_url' => route('dashboard.stripe.connect'),
            'return_url' => route('dashboard.stripe.return'),
            'type' => 'account_onboarding',
        ])->url;
    }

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
