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
     * Cached per application instance (one per request, and fresh in every test)
     * rather than in a static, which would outlive the request.
     */
    private const CACHE_KEY = 'current-shop.resolved';

    public static function get(): ?Shop
    {
        $user = Auth::user();

        if (! $user) {
            return null;
        }

        $cached = app()->bound(self::CACHE_KEY) ? app(self::CACHE_KEY) : null;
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

        app()->instance(self::CACHE_KEY, ['user' => $user->id, 'shop' => $shop]);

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

    public static function forget(): void
    {
        app()->forgetInstance(self::CACHE_KEY);
    }
}
