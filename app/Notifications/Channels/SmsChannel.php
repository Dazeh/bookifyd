<?php

namespace App\Notifications\Channels;

use App\Models\SmsLog;
use App\Notifications\Messages\TextMessage;
use App\Services\Sms;
use App\Support\TextMessages;
use Illuminate\Http\Client\RequestException;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;

/**
 * Sends a notification's toSms() through Twilio, within the shop's monthly allowance, and logs it.
 * Runs on the queue with the notification: if Twilio is down the job is retried; if it refuses
 * the text (a bad number, say), that's logged and not retried.
 */
class SmsChannel
{
    public function __construct(private Sms $sms) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if ($notifiable instanceof \App\Models\Customer && $notifiable->isDemo()) {
            return;   // made-up clients in a demo shop
        }

        $message = $notification->toSms($notifiable);
        if (! $message instanceof TextMessage || ! TextMessages::availableTo($message->shop)) {
            return;
        }

        // One at a time per shop, so two texts at once can't both take the last one left.
        Cache::lock('sms-allowance:'.$message->shop->id, 30)->block(10, function () use ($message) {
            $segments = Sms::segments($message->body);
            $log = fn (string $status, array $extra = []) => SmsLog::create([
                'shop_id' => $message->shop->id,
                'booking_id' => $message->booking?->id,
                'to' => $message->to,
                'body' => $message->body,
                'segments' => $segments,
                'status' => $status,
            ] + $extra);

            if (TextMessages::remaining($message->shop) < 1) {
                $log('over_limit');   // counted, so the admin can see how many more were wanted

                return;
            }

            if (! $from = TextMessages::senderFor($message->shop)) {
                $log('failed', ['error' => 'No sender: set TWILIO_FROM.']);

                return;
            }

            try {
                $sent = $this->sms->send($message->to, $from, $message->body);
            } catch (RequestException $e) {
                if ($e->response->serverError()) {
                    throw $e;   // Twilio is having trouble: try again later
                }
                $log('failed', ['error' => mb_substr($e->response->json('message') ?? $e->getMessage(), 0, 500)]);

                return;
            }

            $log('sent', ['provider_id' => $sent['id']]);
        });
    }
}
