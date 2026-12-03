<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Shop;
use App\Services\BookingService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Point both a platform webhook and a Connect webhook at this URL:
 * checkout.session.completed, checkout.session.expired, account.updated.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, BookingService $bookings): Response
    {
        $secret = config('services.stripe.webhook_secret');
        abort_unless($secret, 404);

        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secret);
        } catch (UnexpectedValueException|SignatureVerificationException) {
            return response('Invalid signature', 400);
        }

        $object = $event->data->object;

        switch ($event->type) {
            case 'checkout.session.completed':
            case 'checkout.session.async_payment_succeeded':
                $booking = $this->bookingFor($object);
                if ($booking && $object->payment_status === 'paid') {
                    $bookings->confirmDeposit($booking, $object->payment_intent);
                }
                break;

            case 'checkout.session.expired':
                $booking = $this->bookingFor($object);
                if ($booking && $booking->status === BookingStatus::PendingPayment) {
                    $bookings->cancel($booking, 'system', 'Deposit not paid in time', refund: false);
                }
                break;

            case 'account.updated':
                Shop::where('stripe_account_id', $object->id)
                    ->update(['stripe_charges_enabled' => (bool) $object->charges_enabled]);
                break;
        }

        return response('ok');
    }

    private function bookingFor(object $session): ?Booking
    {
        $booking = Booking::find($session->metadata->booking_id ?? null);

        // Only trust the event if it matches the checkout we created for this booking.
        return $booking && $booking->stripe_checkout_session_id === $session->id ? $booking : null;
    }
}
