<?php

namespace App\Http\Controllers;

use App\Models\GiftVoucher;
use App\Services\GiftVouchers;
use App\Services\StripeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class GiftVoucherController extends Controller
{
    /** Back from Stripe Checkout: check the payment rather than trusting the redirect, then show the voucher. */
    public function paid(Request $request, GiftVoucher $voucher, StripeService $stripe, GiftVouchers $vouchers): RedirectResponse
    {
        $sessionId = (string) $request->query('session_id');

        if ($sessionId && $sessionId === $voucher->stripe_checkout_session_id && $voucher->status === GiftVoucher::PENDING) {
            try {
                $session = $stripe->retrieveShopCheckout($voucher->shop, $sessionId);
                if ($session->payment_status === 'paid') {
                    $vouchers->activate($voucher, $session->payment_intent);
                }
            } catch (Throwable $e) {
                Log::warning('Could not verify voucher checkout on return; webhook will confirm', ['voucher' => $voucher->id, 'error' => $e->getMessage()]);
            }
        }

        return redirect()->route('voucher.show', ['voucher' => $voucher, 'thanks' => 1]);
    }

    /** The voucher itself, to keep or print. The link is the key: it's only in the emails. */
    public function show(Request $request, GiftVoucher $voucher)
    {
        abort_if($voucher->status === GiftVoucher::PENDING && ! $request->boolean('thanks'), 404);

        return response()->view('gift-voucher', [
            'voucher' => $voucher->loadMissing('shop'),
            'thanks' => $request->boolean('thanks'),
        ])->header('X-Robots-Tag', 'noindex');
    }
}
