<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\BookingService;
use App\Services\StripeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class BookingPaymentController extends Controller
{
    /** Send the customer to Stripe Checkout to pay their deposit. */
    public function pay(Booking $booking, StripeService $stripe): RedirectResponse
    {
        if ($booking->status !== BookingStatus::PendingPayment || $booking->hold_expires_at?->isPast()) {
            return redirect()->route('booking.show', $booking);
        }

        try {
            if ($booking->stripe_checkout_session_id) {
                $session = $stripe->retrieveCheckout($booking, $booking->stripe_checkout_session_id);
                if ($session->status === 'open') {
                    return redirect()->away($session->url);
                }
            }

            return redirect()->away($stripe->createDepositCheckout($booking)->url);
        } catch (Throwable $e) {
            Log::error('Stripe checkout failed', ['booking' => $booking->id, 'error' => $e->getMessage()]);

            return redirect()->route('booking.show', $booking)
                ->with('error', 'We couldn\'t start the payment. Please try again in a moment.');
        }
    }

    /** Customer returns from Stripe; verify the session rather than trusting the redirect. */
    public function paid(Request $request, Booking $booking, StripeService $stripe, BookingService $bookings): RedirectResponse
    {
        $sessionId = (string) $request->query('session_id');

        if ($sessionId && $sessionId === $booking->stripe_checkout_session_id && ! $booking->deposit_paid_at) {
            try {
                $session = $stripe->retrieveCheckout($booking, $sessionId);

                if ($session->payment_status === 'paid') {
                    $bookings->confirmDeposit($booking, $session->payment_intent);
                }
            } catch (Throwable $e) {
                Log::warning('Could not verify checkout on return; webhook will confirm', ['booking' => $booking->id, 'error' => $e->getMessage()]);
            }
        }

        return redirect()->route('booking.show', $booking);
    }
}
