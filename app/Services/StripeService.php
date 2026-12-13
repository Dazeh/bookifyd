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

    /**
     * "Save card only": Stripe Checkout in setup mode, on the shop's own account. Nothing is
     * charged; the card is saved to a customer there so the shop can charge a no-show or late
     * fee later, which the client agrees to on the page.
     */
    public function createCardCheckout(Booking $booking): CheckoutSession
    {
        $booking->loadMissing('shop', 'service', 'extras', 'staff', 'customer');
        $shop = $booking->shop;
        $options = $this->accountOptions($shop);
        abort_unless($options, 409, "This business can't take card payments right now.");

        if (! $booking->stripe_customer_id) {
            $customer = $this->client()->customers->create([
                'name' => $booking->customer->name,
                'email' => $booking->customer->email ?: null,
                'metadata' => ['booking_id' => $booking->id],
            ], $options);
            $booking->update(['stripe_customer_id' => $customer->id]);
        }

        $when = $booking->localStart()->format('D j M, H:i');
        $policy = \App\Services\BookingFees::policySentence($shop);

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'setup',
            'currency' => $shop->currency,
            'payment_method_types' => ['card'],
            'customer' => $booking->stripe_customer_id,
            'client_reference_id' => (string) $booking->id,
            'setup_intent_data' => [
                'description' => "Card for {$booking->reference} – {$booking->serviceSummary()} at {$shop->name}, {$when}",
                'metadata' => ['booking_id' => $booking->id, 'reference' => $booking->reference],
            ],
            'custom_text' => ['submit' => ['message' => mb_strimwidth("{$policy} By saving your card you agree {$shop->name} may charge these fees.", 0, 1200, '…')]],
            'metadata' => ['booking_id' => $booking->id],
            'expires_at' => now()->addMinutes(30)->getTimestamp(),
            'success_url' => route('booking.paid', $booking).'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $booking->manageUrl(),
        ], $options);

        $booking->update(['stripe_checkout_session_id' => $session->id]);

        return $session;
    }

    /**
     * The card saved through a finished setup Checkout, or null if it isn't finished.
     *
     * @return array{customer: string, payment_method: string, brand: ?string, last4: ?string}|null
     */
    public function savedCard(Booking $booking, string $sessionId): ?array
    {
        $session = $this->client()->checkout->sessions->retrieve(
            $sessionId,
            ['expand' => ['setup_intent.payment_method']],
            $this->accountOptions($booking->shop) ?: null,
        );

        $intent = $session->setup_intent;
        if ($session->mode !== 'setup' || $session->status !== 'complete' || ! is_object($intent) || $intent->status !== 'succeeded') {
            return null;
        }

        $method = $intent->payment_method;

        return [
            'customer' => is_string($session->customer) ? $session->customer : ($session->customer->id ?? $booking->stripe_customer_id),
            'payment_method' => is_object($method) ? $method->id : (string) $method,
            'brand' => is_object($method) ? ($method->card->brand ?? null) : null,
            'last4' => is_object($method) ? ($method->card->last4 ?? null) : null,
        ];
    }

    /** Charge a fee to a booking's saved card, without the client there (off-session). */
    public function chargeSavedCard(Booking $booking, int $amount, string $what, string $idempotencyKey): \Stripe\PaymentIntent
    {
        $shop = $booking->shop;
        $options = $this->accountOptions($shop);
        abort_unless($options, 409, "This business can't take card payments right now.");

        $data = [
            'amount' => $amount,
            'currency' => $shop->currency,
            'customer' => $booking->stripe_customer_id,
            'payment_method' => $booking->stripe_payment_method_id,
            'off_session' => true,
            'confirm' => true,
            'description' => "{$what} – {$booking->reference}, {$booking->serviceSummary()}",
            'receipt_email' => $booking->customer->email ?: null,
            'metadata' => ['booking_id' => $booking->id, 'reference' => $booking->reference, 'fee' => $what],
        ];

        $feePercent = (float) config('booking.platform_fee_percent');
        if ($feePercent > 0) {
            $data['application_fee_amount'] = (int) round($amount * $feePercent / 100);
        }

        return $this->client()->paymentIntents->create($data, $options + ['idempotency_key' => $idempotencyKey]);
    }

    /** Refund a payment taken on a shop's own account (e.g. a no-show fee). */
    public function refundPayment(Shop $shop, string $paymentIntentId): void
    {
        $this->client()->refunds->create(
            ['payment_intent' => $paymentIntentId, 'refund_application_fee' => true],
            $this->accountOptions($shop) ?: null,
        );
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

    /** A tip after the visit, paid to the shop's own account (no platform fee is taken from tips). */
    public function createTipCheckout(Booking $booking, int $amount): CheckoutSession
    {
        $booking->loadMissing('shop', 'staff', 'customer');
        $shop = $booking->shop;
        $options = $this->accountOptions($shop);
        abort_unless($options, 409, "This business can't take card payments right now.");

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'customer_email' => $booking->customer->email ?: null,
            'client_reference_id' => 'tip-'.$booking->id,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => $shop->currency,
                    'unit_amount' => $amount,
                    'product_data' => [
                        'name' => "Tip for {$booking->staff->name}",
                        'description' => "{$shop->name}, ".$booking->localStart()->format('j M Y'),
                    ],
                ],
            ]],
            'payment_intent_data' => [
                'description' => "Tip {$booking->reference} for {$booking->staff->name}",
                'metadata' => ['tip_booking_id' => $booking->id],
            ],
            'metadata' => ['tip_booking_id' => $booking->id],
            'expires_at' => now()->addMinutes(30)->getTimestamp(),
            'success_url' => route('booking.tipped', $booking).'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $booking->manageUrl(),
        ], $options);

        $booking->update(['tip_checkout_session_id' => $session->id]);

        return $session;
    }

    /**
     * Joining a membership: Checkout in subscription mode on the shop's own account, so the
     * monthly payments are the shop's. The platform fee is taken as a percentage of each one.
     */
    public function createMembershipCheckout(\App\Models\Membership $membership): CheckoutSession
    {
        $membership->loadMissing('shop', 'customer');
        $shop = $membership->shop;
        $options = $this->accountOptions($shop);
        abort_unless($options, 409, "This business can't take card payments right now.");

        $subscriptionData = ['metadata' => ['membership_id' => $membership->id, 'shop_id' => $shop->id], 'description' => "{$membership->name} at {$shop->name}"];
        $feePercent = (float) config('booking.platform_fee_percent');
        if ($feePercent > 0) {
            $subscriptionData['application_fee_percent'] = $feePercent;
        }

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'subscription',
            'customer_email' => $membership->customer->email ?: null,
            'client_reference_id' => 'membership-'.$membership->id,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => $shop->currency,
                    'unit_amount' => $membership->price,
                    'recurring' => ['interval' => 'month'],
                    'product_data' => ['name' => "{$membership->name} – {$shop->name}"],
                ],
            ]],
            'subscription_data' => $subscriptionData,
            'metadata' => ['membership_id' => $membership->id],
            'expires_at' => now()->addMinutes(30)->getTimestamp(),
            'success_url' => route('membership.joined', $membership).'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $shop->membershipsUrl(),
        ], $options);

        $membership->update(['stripe_checkout_session_id' => $session->id]);

        return $session;
    }

    public function retrieveSubscription(Shop $shop, string $subscriptionId): \Stripe\Subscription
    {
        return $this->client()->subscriptions->retrieve($subscriptionId, [], $this->accountOptions($shop) ?: null);
    }

    public function updateSubscription(Shop $shop, string $subscriptionId, array $changes): \Stripe\Subscription
    {
        return $this->client()->subscriptions->update($subscriptionId, $changes, $this->accountOptions($shop) ?: null);
    }

    /**
     * Stripe's page for a member to change the card their membership is paid with, on the shop's
     * account. Connected accounts don't start with a customer portal set up, so one is made (once).
     */
    public function membershipPortalUrl(\App\Models\Membership $membership, string $returnUrl): string
    {
        $shop = $membership->shop;
        $options = $this->accountOptions($shop);
        abort_unless($options && $membership->stripe_customer_id, 409);

        $configuration = \Illuminate\Support\Facades\Cache::rememberForever('stripe-portal-config:'.$shop->stripe_account_id, fn () => $this->client()->billingPortal->configurations->create([
            'business_profile' => ['headline' => "{$shop->name} membership"],
            'features' => [
                'payment_method_update' => ['enabled' => true],
                'invoice_history' => ['enabled' => true],
            ],
        ], $options)->id);

        return $this->client()->billingPortal->sessions->create([
            'customer' => $membership->stripe_customer_id,
            'configuration' => $configuration,
            'return_url' => $returnUrl,
        ], $options)->url;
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
