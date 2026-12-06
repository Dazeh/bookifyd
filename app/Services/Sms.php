<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Sends text messages through Twilio's REST API (no SDK needed), and the rules for numbers,
 * sender names and message length. Tests fake it with Http::fake().
 */
class Sms
{
    /** Mobile numbers texts may go to: UK and Ireland only, so a typo can't send to a costly foreign number. */
    private const MOBILES = [
        '44' => '/^7\d{9}$/',     // UK: 07xxx xxxxxx
        '353' => '/^8\d{8}$/',    // Ireland: 08x xxx xxxx
    ];

    /** Characters that take two places in a standard text. */
    private const GSM_EXTENDED = '^{}\\[~]|€';

    private const GSM_BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    public function configured(): bool
    {
        return filled(config('services.twilio.sid')) && filled(config('services.twilio.token'));
    }

    /**
     * Send a text. Returns Twilio's message id and status.
     *
     * @throws \Illuminate\Http\Client\RequestException  Twilio refused it (4xx: bad number etc.) or is down (5xx)
     */
    public function send(string $to, string $from, string $body): array
    {
        $sid = config('services.twilio.sid');

        $params = ['To' => $to, 'From' => $from, 'Body' => $body];
        if ($callback = $this->statusCallbackUrl()) {
            $params['StatusCallback'] = $callback;
        }

        $response = Http::withBasicAuth($sid, config('services.twilio.token'))
            ->asForm()->timeout(15)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", $params)
            ->throw();

        return ['id' => $response->json('sid'), 'status' => $response->json('status')];
    }

    /** Where Twilio reports delivery. Only on a public https address (it can't reach a local one). */
    public function statusCallbackUrl(): ?string
    {
        $url = route('twilio.status');

        return str_starts_with($url, 'https://') ? $url : null;
    }

    /** Twilio signs its webhooks with the auth token: HMAC-SHA1 of the URL and the sorted form fields. */
    public function validSignature(Request $request, string $url): bool
    {
        $signature = (string) $request->header('X-Twilio-Signature');
        $token = (string) config('services.twilio.token');
        if ($signature === '' || $token === '') {
            return false;
        }

        $params = $request->post();
        ksort($params);
        $data = $url;
        foreach ($params as $key => $value) {
            $data .= $key.$value;
        }

        return hash_equals(base64_encode(hash_hmac('sha1', $data, $token, true)), $signature);
    }

    /** A UK or Irish mobile number in international form (+447...), or null if it isn't one. */
    public static function mobileNumber(?string $raw, string $country = 'GB'): ?string
    {
        $digits = preg_replace('/[^\d+]/', '', (string) $raw);
        $digits = preg_replace('/^00/', '+', $digits);

        if (str_starts_with($digits, '+')) {
            $digits = substr($digits, 1);
            foreach (self::MOBILES as $code => $pattern) {
                if (str_starts_with($digits, $code)) {
                    $local = preg_replace('/^0/', '', substr($digits, strlen($code)));   // +44 (0)7...

                    return preg_match($pattern, $local) ? "+$code$local" : null;
                }
            }

            return null;
        }

        // A local number: the shop's country first, then the other one.
        $local = ltrim($digits, '0');
        $codes = strtoupper($country) === 'IE' ? ['353', '44'] : ['44', '353'];
        foreach ($codes as $code) {
            if (str_starts_with($digits, '0') && preg_match(self::MOBILES[$code], $local)) {
                return "+$code$local";
            }
        }

        return null;
    }

    /** A sender name phones will show: up to 11 letters, numbers and spaces, with at least one letter. */
    public static function senderName(?string $name): ?string
    {
        $clean = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 ]/', '', Str::ascii((string) $name))));
        $clean = trim(substr($clean, 0, 11));

        return preg_match('/[A-Za-z]/', $clean) ? $clean : null;
    }

    /** How many parts a message is billed as: 160 characters for one (153 each when split), 70/67 with emoji and the like. */
    public static function segments(string $body): int
    {
        $standard = true;
        $length = 0;
        foreach (mb_str_split($body) as $char) {
            if (str_contains(self::GSM_EXTENDED, $char)) {
                $length += 2;
            } elseif (str_contains(self::GSM_BASIC, $char)) {
                $length++;
            } else {
                $standard = false;
                break;
            }
        }

        if (! $standard) {
            $length = mb_strlen($body);

            return $length <= 70 ? 1 : (int) ceil($length / 67);
        }

        return $length <= 160 ? 1 : (int) ceil($length / 153);
    }
}
