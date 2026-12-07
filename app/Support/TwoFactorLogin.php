<?php

namespace App\Support;

use App\Models\User;

/**
 * The step between a right password and being logged in, for people with two-factor login on.
 * The login forms check the password, then hand over here; the challenge page
 * (auth.two-factor-challenge) asks for the code and finishes the login.
 */
class TwoFactorLogin
{
    private const KEY = 'two_factor.login';

    /** Minutes to enter the code before starting again. */
    private const MINUTES = 10;

    /**
     * True if the person needs to enter a code first (then send them to route('two-factor.login')).
     * $redirect is where to go afterwards; null for the page they were trying to reach.
     */
    public static function start(User $user, bool $remember, ?string $redirect = null): bool
    {
        if (! $user->hasTwoFactor()) {
            return false;
        }

        session()->put(self::KEY, ['id' => $user->id, 'remember' => $remember, 'redirect' => $redirect, 'at' => time()]);

        return true;
    }

    /** ['user' => User, 'remember' => bool, 'redirect' => ?string], or null if there's no login waiting for a code. */
    public static function pending(): ?array
    {
        $pending = session(self::KEY);

        if (! $pending || time() - $pending['at'] > self::MINUTES * 60 || ! ($user = User::find($pending['id'])) || ! $user->hasTwoFactor()) {
            return null;
        }

        return ['user' => $user, 'remember' => $pending['remember'], 'redirect' => $pending['redirect']];
    }

    public static function clear(): void
    {
        session()->forget(self::KEY);
    }
}
