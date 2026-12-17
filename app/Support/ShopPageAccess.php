<?php

namespace App\Support;

use App\Models\Shop;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;

/** Who can see a page of a shop's website (a service, a news post): anyone once it's live, the team before. */
class ShopPageAccess
{
    public static function check(Shop $shop): void
    {
        $team = (bool) Auth::user()?->canAccessShop($shop);
        abort_unless($shop->is_published || $team, 404);

        // Subscription lapsed: visitors get a holding page (the team can still see the site).
        if ($shop->is_published && ! $shop->isSubscribed() && ! $team) {
            throw new HttpResponseException(response()->view('shop-site.unavailable', ['shop' => $shop], 503));
        }
    }
}
