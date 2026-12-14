<?php

namespace App\Support;

use App\Models\Shop;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Who has the app open right now. Every request (including the dashboard's and admin's
 * background checks every 20 seconds) stamps users.last_seen_at, at most once a minute.
 * Browsers slow those checks right down in background tabs, so "online" means they're
 * actually looking at it. An admin logged in as someone doesn't make them look online.
 */
class Presence
{
    /** Seen within this long counts as online. */
    public const ONLINE_SECONDS = 120;

    /** Write at most this often per person. */
    private const WRITE_EVERY_SECONDS = 60;

    public static function touch(): void
    {
        $user = Auth::user();
        if (! $user || Impersonation::active()) {
            return;
        }
        if ($user->last_seen_at && $user->last_seen_at->gt(now()->subSeconds(self::WRITE_EVERY_SECONDS))) {
            return;
        }

        $now = now();
        // Straight to the table: no updated_at bump, no model events.
        DB::table('users')->where('id', $user->id)->update(['last_seen_at' => $now]);
        $user->setAttribute('last_seen_at', $now);
        $user->syncOriginalAttribute('last_seen_at');
    }

    public static function isOnline(?Carbon $lastSeen): bool
    {
        return $lastSeen !== null && $lastSeen->gt(now()->subSeconds(self::ONLINE_SECONDS));
    }

    public static function cutoff(): Carbon
    {
        return now()->subSeconds(self::ONLINE_SECONDS);
    }

    /** The owner and active team members with logins. */
    public static function shopPeople(Shop $shop)
    {
        return User::query()
            ->where('id', $shop->owner_id)
            ->orWhereIn('id', Staff::where('shop_id', $shop->id)->where('is_active', true)->whereNotNull('user_id')->select('user_id'))
            ->orderByDesc('last_seen_at')
            ->get();
    }

    /** When anyone at the shop was last seen, keyed by shop id, for a list of shops. */
    public static function lastSeenForShops(iterable $shopIds): array
    {
        $ids = collect($shopIds)->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $owners = Shop::whereIn('shops.id', $ids)->join('users', 'users.id', '=', 'shops.owner_id')
            ->select('shops.id as shop_id', 'users.last_seen_at');
        $staff = Staff::whereIn('staff.shop_id', $ids)->where('staff.is_active', true)
            ->join('users', 'users.id', '=', 'staff.user_id')
            ->select('staff.shop_id', 'users.last_seen_at');

        return DB::query()->fromSub($owners->unionAll($staff), 'seen')
            ->whereNotNull('last_seen_at')
            ->groupBy('shop_id')
            ->selectRaw('shop_id, max(last_seen_at) as last_seen_at')
            ->pluck('last_seen_at', 'shop_id')
            ->map(fn ($at) => Carbon::parse($at))
            ->all();
    }

    /** Is any platform admin around (for "Support is online" on the shop side)? */
    public static function supportOnline(): bool
    {
        return User::where('is_admin', true)->where('last_seen_at', '>', self::cutoff())->exists();
    }
}
