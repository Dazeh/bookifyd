<?php

namespace App\Support;

use App\Models\Shop;
use Illuminate\Support\Facades\Auth;

/**
 * Resolves the shop the signed-in user is working in. Users can belong to
 * several shops; the selection is kept in the session.
 */
class CurrentShop
{
    /**
     * Cached on the current request (not in a static or the container, which can
     * outlive it, e.g. across several requests in one test).
     */
    private const CACHE_KEY = 'current-shop.resolved';

    public static function get(): ?Shop
    {
        $user = Auth::user();

        if (! $user) {
            return null;
        }

        $cached = request()->attributes->get(self::CACHE_KEY);
        if ($cached && $cached['user'] === $user->id) {
            return $cached['shop'];
        }

        $shop = null;

        if ($id = session('current_shop_id')) {
            $candidate = Shop::find($id);
            $shop = $candidate && $user->canAccessShop($candidate) ? $candidate : null;
        }

        $shop ??= $user->accessibleShops()->first();

        if ($shop) {
            session(['current_shop_id' => $shop->id]);
        }

        request()->attributes->set(self::CACHE_KEY, ['user' => $user->id, 'shop' => $shop]);

        return $shop;
    }

    public static function getOrFail(): Shop
    {
        return self::get() ?? abort(403, 'No shop selected.');
    }

    public static function set(Shop $shop): void
    {
        session(['current_shop_id' => $shop->id]);
        self::forget();
    }

    public static function canManage(): bool
    {
        $shop = self::get();

        return $shop !== null && (bool) Auth::user()?->canManageShop($shop);
    }

    /**
     * The team member whose bookings and clients the signed-in user is limited to, or null if they
     * see everyone's: owners and managers always do, other staff only if the shop allows it.
     * Staff with no team record here get 0, which matches nothing.
     */
    public static function onlyStaffId(): ?int
    {
        $shop = self::get();

        if (! $shop || self::canManage() || $shop->staff_see_all_bookings) {
            return null;
        }

        return (int) $shop->staff()->where('user_id', Auth::id())->value('id');
    }

    public static function forget(): void
    {
        request()->attributes->remove(self::CACHE_KEY);
    }
}
