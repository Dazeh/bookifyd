<?php

namespace App\Http\Controllers;

use App\Models\InstagramAccount;
use App\Services\Instagram;
use App\Support\CurrentShop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Connecting a shop's Instagram account, and the callbacks Meta requires of the app. */
class InstagramController extends Controller
{
    /** Off to Instagram's login, remembering which shop asked (and a one-time state to check on return). */
    public function connect(Request $request): RedirectResponse
    {
        abort_unless(Instagram::availableTo(CurrentShop::getOrFail()), 404);

        $state = Str::random(40);
        $request->session()->put('instagram_connect', ['state' => $state, 'shop' => CurrentShop::getOrFail()->id]);

        return redirect()->away(Instagram::authorizeUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $pending = $request->session()->pull('instagram_connect');
        $shop = CurrentShop::getOrFail();
        $back = redirect()->route('dashboard.website');

        if (! $pending || ! hash_equals($pending['state'], (string) $request->query('state')) || $pending['shop'] !== $shop->id) {
            return $back->with('instagram', 'That Instagram connection had expired. Please try again.');
        }
        if ($request->filled('error') || ! $request->filled('code')) {
            // Pressed "Cancel" on Instagram's screen.
            return $back->with('instagram', 'Instagram wasn\'t connected.');
        }

        try {
            $account = Instagram::connect($shop, (string) $request->query('code'), $request->user()->id);
        } catch (\Throwable $e) {
            Log::warning('Instagram connect failed', ['shop' => $shop->id, 'error' => $e->getMessage()]);

            return $back->with('instagram', 'Instagram couldn\'t be connected. Check it\'s a Business or Creator account, then try again.');
        }

        return $back->with('instagram', 'Connected @'.$account->username.'. Add a Reels section and choose your reels.');
    }

    /** Meta's "Deauthorize callback": the person removed our app from their Instagram. */
    public function deauthorize(Request $request): JsonResponse
    {
        $data = Instagram::parseSignedRequest($request->input('signed_request'));
        abort_unless($data && isset($data['user_id']), 400);

        $this->forgetAccount((string) $data['user_id']);

        return response()->json(['ok' => true]);
    }

    /** Meta's "Data deletion request" callback: delete what we hold and give a page to check it was done. */
    public function deletion(Request $request): JsonResponse
    {
        $data = Instagram::parseSignedRequest($request->input('signed_request'));
        abort_unless($data && isset($data['user_id']), 400);

        $this->forgetAccount((string) $data['user_id']);
        $code = Str::lower(Str::random(16));

        return response()->json([
            'url' => \App\Support\MainSite::route('instagram.deletion.status', ['code' => $code]),
            'confirmation_code' => $code,
        ]);
    }

    /** Where Meta sends the person to check their deletion request. Everything is deleted at once. */
    public function deletionStatus(string $code)
    {
        abort_unless(preg_match('/^[a-z0-9]{16}$/', $code), 404);

        return response()->view('instagram-deletion', ['code' => $code]);
    }

    private function forgetAccount(string $igUserId): void
    {
        InstagramAccount::where('ig_user_id', $igUserId)->with('shop')->get()->each(function (InstagramAccount $account) {
            if ($account->shop) {
                Instagram::forget($account->shop);
            }
            $account->delete();
        });
    }
}
