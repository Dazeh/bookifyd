<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\GiftVoucher;
use App\Models\Shop;
use App\Services\BillingService;
use App\Services\BookingService;
use App\Services\GiftVouchers;
use App\Support\Health;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Point both a platform webhook and a Connect webhook at this URL, each with its own
 * signing secret (STRIPE_WEBHOOK_SECRET / STRIPE_CONNECT_WEBHOOK_SECRET).
 *   Platform: checkout.session.completed, checkout.session.async_payment_succeeded,
 *             checkout.session.expired, customer.subscription.created/updated/deleted/
 *             paused/resumed, invoice.paid
 *   Connect:  account.updated, plus the three checkout.session events (deposits are
 *             taken on the shop's own account, so their events arrive here), and
 *             customer.subscription.updated/deleted for clients' memberships
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, BookingService $bookings, BillingService $billing): Response
    {
        // Each Stripe endpoint has its own signing secret: accept an event signed with either.
        $secrets = array_filter([config('services.stripe.webhook_secret'), config('services.stripe.connect_webhook_secret')]);
        abort_unless($secrets, 404);

        $event = null;
        foreach ($secrets as $secret) {
            try {
                $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secret);
                // For admin → System: when each endpoint last heard from Stripe.
                Health::mark($secret === config('services.stripe.webhook_secret') ? 'webhook:platform' : 'webhook:connect', ['type' => $event->type]);
                break;
            } catch (SignatureVerificationException) {
                continue;
            } catch (UnexpectedValueException) {
                return response('Invalid payload', 400);
            }
        }

        if (! $event) {
            return response('Invalid signature', 400);
        }

        $object = $event->data->object;

        switch ($event->type) {
            case 'checkout.session.completed':
            case 'checkout.session.async_payment_succeeded':
                // A client joining a shop's membership (a subscription on the shop's own account).
                if ($membership = $this->membershipFor($object)) {
                    if ($object->status === 'complete' && $object->subscription) {
                        app(\App\Services\Memberships::class)->activate($membership, is_string($object->subscription) ? $object->subscription : $object->subscription->id);
                    }
                    break;
                }

                // A shop starting its subscription (deposits are mode=payment).
                if ($object->mode === 'subscription') {
                    if ($object->subscription) {
                        $billing->syncSubscription($object->subscription);
                    }
                    break;
                }

                // A gift voucher bought on a shop's website.
                if ($voucher = $this->voucherFor($object)) {
                    if ($object->payment_status === 'paid') {
                        app(GiftVouchers::class)->activate($voucher, $object->payment_intent);
                    }
                    break;
                }

                // A tip left after a visit.
                $tipped = Booking::find($object->metadata->tip_booking_id ?? null);
                if ($tipped && $tipped->tip_checkout_session_id === $object->id) {
                    if ($object->payment_status === 'paid') {
                        $bookings->recordOnlineTip($tipped, (int) $object->amount_total, $object->payment_intent);
                    }
                    break;
                }

                $booking = $this->bookingFor($object);

                // "Save card only": a card saved, nothing paid. Look the card up rather than trust the event.
                if ($booking && $object->mode === 'setup') {
                    if ($booking->card_required && ($card = app(\App\Services\StripeService::class)->savedCard($booking, $object->id))) {
                        $bookings->confirmCard($booking, $card);
                    }
                    break;
                }

                if ($booking && $object->payment_status === 'paid') {
                    $bookings->confirmDeposit($booking, $object->payment_intent);
                }
                break;

            case 'checkout.session.expired':
                if ($voucher = $this->voucherFor($object)) {
                    app(GiftVouchers::class)->abandon($voucher);
                    break;
                }

                $booking = $this->bookingFor($object);
                if ($booking && $booking->status === BookingStatus::PendingPayment) {
                    $bookings->cancel($booking, 'system', $booking->card_required ? 'Card not added in time' : 'Deposit not paid in time', refund: false);
                }
                break;

            case 'customer.subscription.created':
            case 'customer.subscription.updated':
            case 'customer.subscription.deleted':
            case 'customer.subscription.paused':
            case 'customer.subscription.resumed':
                // A membership renewing, failing or ending (from a shop's account), or a shop's own plan.
                if (($object->metadata->membership_id ?? null) && ($membership = \App\Services\Memberships::forSubscription($object->id))) {
                    app(\App\Services\Memberships::class)->sync($membership, $object);
                    break;
                }
                $billing->syncSubscription($object);
                break;

            case 'invoice.paid':
                // Platform income, for the admin Insights page.
                $billing->recordInvoice($object);
                break;

            case 'account.updated':
                Shop::where('stripe_account_id', $object->id)
                    ->update(['stripe_charges_enabled' => (bool) $object->charges_enabled]);
                break;
        }

        return response('ok');
    }

    private function membershipFor(object $session): ?\App\Models\Membership
    {
        $membership = \App\Models\Membership::find($session->metadata->membership_id ?? null);

        // Only trust the event if it matches the checkout we created for this membership.
        return $membership && $membership->stripe_checkout_session_id === $session->id ? $membership : null;
    }

    private function voucherFor(object $session): ?GiftVoucher
    {
        $voucher = GiftVoucher::find($session->metadata->gift_voucher_id ?? null);

        // Only trust the event if it matches the checkout we created for this voucher.
        return $voucher && $voucher->stripe_checkout_session_id === $session->id ? $voucher : null;
    }

    private function bookingFor(object $session): ?Booking
    {
        $booking = Booking::find($session->metadata->booking_id ?? null);

        // Only trust the event if it matches the checkout we created for this booking.
        return $booking && $booking->stripe_checkout_session_id === $session->id ? $booking : null;
    }
}
