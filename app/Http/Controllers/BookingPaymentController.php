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
    /** Send the customer to Stripe Checkout to pay their deposit, or to save a card ("Save card only" shops). */
    public function pay(Booking $booking, StripeService $stripe): RedirectResponse
    {
        if ($booking->status !== BookingStatus::PendingPayment || $booking->hold_expires_at?->isPast()) {
            return redirect()->away($booking->manageUrl());
        }

        try {
            if ($booking->stripe_checkout_session_id) {
                $session = $stripe->retrieveCheckout($booking, $booking->stripe_checkout_session_id);
                if ($session->status === 'open') {
                    return redirect()->away($session->url);
                }
            }

            return redirect()->away(($booking->card_required ? $stripe->createCardCheckout($booking) : $stripe->createDepositCheckout($booking))->url);
        } catch (Throwable $e) {
            Log::error('Stripe checkout failed', ['booking' => $booking->id, 'error' => $e->getMessage()]);

            return redirect()->away($booking->manageUrl())
                ->with('error', 'We couldn\'t start the payment. Please try again in a moment.');
        }
    }

    /** Back from tipping: check the payment rather than trusting the redirect. */
    public function tipped(Request $request, Booking $booking, StripeService $stripe, BookingService $bookings): RedirectResponse
    {
        $sessionId = (string) $request->query('session_id');

        if ($sessionId && $sessionId === $booking->tip_checkout_session_id && $booking->online_tip === 0) {
            try {
                $session = $stripe->retrieveShopCheckout($booking->shop, $sessionId);
                if ($session->payment_status === 'paid') {
                    $bookings->recordOnlineTip($booking, (int) $session->amount_total, $session->payment_intent);
                }
            } catch (Throwable $e) {
                Log::warning('Could not verify tip checkout on return; webhook will confirm', ['booking' => $booking->id, 'error' => $e->getMessage()]);
            }
        }

        return redirect()->away($booking->manageUrl())->with('status', 'Thank you! Your tip has been sent.');
    }

    /** Customer returns from Stripe; verify the session rather than trusting the redirect. */
    public function paid(Request $request, Booking $booking, StripeService $stripe, BookingService $bookings): RedirectResponse
    {
        $sessionId = (string) $request->query('session_id');

        // "Save card only": nothing was paid, a card was saved.
        if ($booking->card_required) {
            if ($sessionId && $sessionId === $booking->stripe_checkout_session_id && ! $booking->card_saved_at) {
                try {
                    if ($card = $stripe->savedCard($booking, $sessionId)) {
                        $bookings->confirmCard($booking, $card);
                    }
                } catch (Throwable $e) {
                    Log::warning('Could not verify card setup on return; webhook will confirm', ['booking' => $booking->id, 'error' => $e->getMessage()]);
                }
            }

            return redirect()->away($booking->manageUrl());
        }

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

        return redirect()->away($booking->manageUrl());
    }
}
