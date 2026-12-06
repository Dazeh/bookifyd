<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Shop;
use App\Models\SmsLog;
use App\Services\Sms;
use Illuminate\Support\Carbon;

/**
 * Who gets text message reminders. Off for the whole platform until an admin turns it on
 * (admin → Settings): for shops they choose, or for all. Each shop gets an allowance of texts a
 * month in its plan; past it, reminders go by email only.
 */
class TextMessages
{
    public const MODES = ['off' => 'Off', 'chosen' => 'Only shops I choose', 'all' => 'All shops'];

    public const SENDERS = ['shop' => "Each shop's name", 'platform' => 'One sender for every shop (TWILIO_FROM)'];

    /**
     * A booking made less than this many hours before its reminder doesn't get a text: the reminder
     * would land minutes after they booked (they've just had the confirmation email anyway).
     */
    public const MIN_HOURS_BEFORE = 12;

    public static function mode(): string
    {
        return array_key_exists(config('platform.sms'), self::MODES) ? config('platform.sms') : 'off';
    }

    public static function allowance(): int
    {
        return max(0, (int) config('platform.sms_allowance'));
    }

    /** The platform lets this shop text (the shop may still have switched reminders off). */
    public static function availableTo(Shop $shop): bool
    {
        return app(Sms::class)->configured() && match (self::mode()) {
            'all' => true,
            'chosen' => $shop->sms_allowed,
            default => false,
        };
    }

    /** This shop texts its clients a reminder. */
    public static function onFor(Shop $shop): bool
    {
        return $shop->sms_reminders && self::availableTo($shop);
    }

    /** This booking gets a reminder text now (if the shop has texts left this month). */
    public static function shouldText(Booking $booking): bool
    {
        return $booking->text_reminder
            && $booking->created_at?->lte(now()->subHours(self::MIN_HOURS_BEFORE))
            && self::onFor($booking->shop)
            && Sms::mobileNumber($booking->customer?->phone, $booking->shop->country ?? 'GB') !== null;
    }

    /** Who the texts come from: the shop's chosen name, its own name, or the platform's sender. */
    public static function senderFor(Shop $shop): ?string
    {
        if (config('platform.sms_sender') === 'shop'
            && ($name = Sms::senderName($shop->sms_sender) ?? Sms::senderName($shop->name))) {
            return $name;
        }

        return config('services.twilio.from') ?: null;
    }

    /** The start of this month, in the shop's time zone. */
    public static function monthStart(Shop $shop): Carbon
    {
        return Carbon::now($shop->timezone ?: config('app.timezone'))->startOfMonth()->utc();
    }

    public static function usedThisMonth(Shop $shop): int
    {
        return SmsLog::counted()->where('shop_id', $shop->id)->where('created_at', '>=', self::monthStart($shop))->count();
    }

    public static function remaining(Shop $shop): int
    {
        return max(0, self::allowance() - self::usedThisMonth($shop));
    }

    /** What one text part roughly costs, in pence. */
    public static function partCost(): float
    {
        return max(0, (float) config('platform.sms_part_cost'));
    }
}
