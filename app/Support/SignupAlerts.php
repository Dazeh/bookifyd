<?php

namespace App\Support;

use App\Models\Shop;
use App\Models\User;
use App\Notifications\NewSignup;
use Illuminate\Support\Facades\Notification;

/** Emails owner admins when someone creates an account, as chosen in admin → Settings. */
class SignupAlerts
{
    public const MODES = [
        'all' => 'Everyone who signs up',
        'business' => 'Businesses only',
        'off' => 'Off',
    ];

    /** @param  string  $kind  business | client | team */
    public static function send(User $user, string $kind, ?Shop $shop = null): void
    {
        $mode = config('platform.signup_alerts');
        if ($mode === 'off' || ($mode === 'business' && $kind !== 'business') || ! array_key_exists($mode, self::MODES)) {
            return;
        }

        $admins = User::where('is_admin', true)->where(fn ($q) => $q->whereNull('admin_role')->orWhere('admin_role', '!=', 'support'))
            ->whereKeyNot($user->id)->get();

        rescue(fn () => Notification::send($admins, new NewSignup($user, $kind, $shop)), report: true);
    }
}
