<?php

namespace App\Listeners;

use App\Models\Shop;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\NewSignup;
use Illuminate\Notifications\Events\NotificationSending;

/**
 * Demo shops (admin → shop → "Demo shop") send no emails or texts: not to clients who
 * book them, not to the shop or its team. In-app alerts still show in the dashboard.
 * Returning false from a NotificationSending listener stops that channel's send.
 */
class SkipDemoShopMessages
{
    private const CHANNELS = ['mail', SmsChannel::class];

    /** Messages to us, the platform admins, still go (e.g. a new sign-up). */
    private const ADMIN_ONLY = [NewSignup::class];

    public function sending(NotificationSending $event): bool
    {
        if (! in_array($event->channel, self::CHANNELS, true) || in_array($event->notification::class, self::ADMIN_ONLY, true)) {
            return true;
        }

        return ! (self::shopFor($event->notification)?->is_demo ?? false);
    }

    /** The shop a notification is about, from whatever it carries (a booking, voucher, review, team member…). */
    public static function shopFor(object $notification): ?Shop
    {
        $shop = $notification->shop ?? null;
        if ($shop instanceof Shop) {
            return $shop;
        }

        foreach (['booking', 'voucher', 'review', 'staff', 'entry'] as $property) {
            if (($notification->{$property} ?? null)?->shop instanceof Shop) {
                return $notification->{$property}->shop;
            }
        }

        return ($notification->fee ?? null)?->booking?->shop;
    }
}
