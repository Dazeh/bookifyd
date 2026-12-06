<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * A platform admin seeing the app as another user, to help with support. The admin's id is kept
 * in the session; while it's there, a bar shows on every page and some actions are blocked
 * (passwords, deleting the account, billing and Stripe). Everything done is logged under the admin.
 */
class Impersonation
{
    private const KEY = 'impersonator_id';

    public static function active(): bool
    {
        return session()->has(self::KEY) && Auth::check();
    }

    /** The admin doing the impersonating, if any. */
    public static function impersonator(): ?User
    {
        return self::active() ? User::find(session(self::KEY)) : null;
    }

    /** Whoever is really at the keyboard: the admin while impersonating, otherwise the signed-in user. */
    public static function realUser(): ?User
    {
        return self::impersonator() ?? Auth::user();
    }

    public static function canImpersonate(User $admin, User $target): bool
    {
        return $admin->is_admin && ! $target->is_admin && $admin->id !== $target->id && ! self::active();
    }

    public static function start(User $admin, User $target): void
    {
        abort_unless(self::canImpersonate($admin, $target), 403);

        ActivityLog::record('admin.impersonated', "Logged in as {$target->name} ({$target->email})", user: $target);

        Auth::guard('web')->login($target);
        session()->regenerate();
        session()->forget('current_shop_id');
        session([self::KEY => $admin->id]);
    }

    /** Back to the admin's own account. Returns the user they were viewing as. */
    public static function stop(): ?User
    {
        $admin = self::impersonator();
        $target = Auth::user();
        session()->forget([self::KEY, 'current_shop_id']);

        if (! $admin) {
            return null;
        }

        Auth::guard('web')->login($admin);
        session()->regenerate();
        ActivityLog::record('admin.stopped_impersonating', "Stopped viewing as {$target?->name}", user: $target);

        return $target;
    }
}
