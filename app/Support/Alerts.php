<?php

namespace App\Support;

use App\Models\Shop;
use App\Models\Staff;
use App\Models\User;
use App\Notifications\InAppAlert;
use Illuminate\Support\Facades\Notification;

/**
 * Puts something under the bell for the people running a shop: the owner,
 * its managers, and (for something about one person's diary) that team member.
 */
class Alerts
{
    public static function forShop(Shop $shop, string $title, ?string $body = null, ?string $url = null, string $icon = 'bell', ?Staff $staff = null): void
    {
        if ($shop->is_demo) {
            return;
        }

        $ids = Staff::where('shop_id', $shop->id)->where('is_active', true)->whereNotNull('user_id')
            ->where(fn ($q) => $q->where('role', 'manager')->when($staff, fn ($q) => $q->orWhere('id', $staff->id)))
            ->pluck('user_id')
            ->push($shop->owner_id)
            ->filter()->unique();

        rescue(fn () => Notification::sendNow(User::whereIn('id', $ids)->get(), new InAppAlert($shop->id, $title, $body, $url, $icon)));
    }
}
