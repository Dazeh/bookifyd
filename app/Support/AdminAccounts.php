<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\AccountCreated;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Accounts made by a platform admin (Admin → Users, or an owner for a new shop). */
class AdminAccounts
{
    /** A new account with a random password; with $welcome, they're emailed a link to choose their own. */
    public static function create(string $name, string $email, bool $welcome = true, ?string $shopName = null): User
    {
        $user = User::forceCreate([
            'name' => $name,
            'email' => Str::lower(trim($email)),
            'password' => Hash::make(Str::random(40)),
        ]);

        if ($welcome) {
            self::sendWelcome($user, $shopName);
        }

        return $user;
    }

    public static function sendWelcome(User $user, ?string $shopName = null): void
    {
        $user->notify(new AccountCreated(Password::broker()->createToken($user), $shopName));
    }
}
