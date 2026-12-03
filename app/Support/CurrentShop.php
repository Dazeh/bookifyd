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
    private static ?Shop $resolved = null;

    private static ?int $resolvedForUser = null;

    public static function get(): ?Shop
    {
        $user = Auth::user();

        if (! $user) {
            return null;
        }

        if (self::$resolved && self::$resolvedForUser === $user->id) {
            return self::$resolved;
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

        self::$resolvedForUser = $user->id;

        return self::$resolved = $shop;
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
        self::$resolved = null;
        self::$resolvedForUser = null;
    }
}
