<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Support\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SwitchShopController extends Controller
{
    public function __invoke(Request $request, Shop $shop): RedirectResponse
    {
        abort_unless($request->user()->canAccessShop($shop), 403);

        CurrentShop::set($shop);

        return redirect()->route('dashboard');
    }
}
