<?php

namespace App\Http\Controllers;

use App\Models\SmsLog;
use App\Services\Sms;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Twilio says whether a text was delivered (the StatusCallback set in App\Services\Sms). */
class TwilioStatusController extends Controller
{
    private const STATUSES = ['delivered' => 'delivered', 'undelivered' => 'undelivered', 'failed' => 'failed_after_send'];

    public function __invoke(Request $request, Sms $sms): Response
    {
        // Signed against the address we gave Twilio, which behind Cloudflare may differ from what PHP sees.
        abort_unless($sms->validSignature($request, (string) $sms->statusCallbackUrl()), 403);

        $status = self::STATUSES[$request->post('MessageStatus')] ?? null;
        if ($status && ($id = $request->post('MessageSid'))) {
            SmsLog::where('provider_id', $id)->update(array_filter([
                'status' => $status,
                'error' => $request->post('ErrorCode') ? 'Twilio error '.$request->post('ErrorCode') : null,
            ]));
        }

        return response()->noContent();
    }
}
