<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use App\Services\Memberships;
use App\Services\StripeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class MembershipController extends Controller
{
    /** Back from Stripe Checkout: check the subscription rather than trusting the redirect. */
    public function joined(Request $request, Membership $membership, StripeService $stripe, Memberships $memberships): RedirectResponse
    {
        $sessionId = (string) $request->query('session_id');

        if ($sessionId && $sessionId === $membership->stripe_checkout_session_id && $membership->status === Membership::PENDING) {
            try {
                $session = $stripe->retrieveShopCheckout($membership->shop, $sessionId);
                if ($session->status === 'complete' && $session->subscription) {
                    $memberships->activate($membership, is_string($session->subscription) ? $session->subscription : $session->subscription->id);
                }
            } catch (Throwable $e) {
                Log::warning('Could not verify membership checkout on return; webhook will confirm', ['membership' => $membership->id, 'error' => $e->getMessage()]);
            }
        }

        return redirect()->away($membership->shop->membershipsUrl())->with('status', 'Welcome! Your membership has started.');
    }
}
