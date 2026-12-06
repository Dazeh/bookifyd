<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ImpersonationController extends Controller
{
    public function start(Request $request, User $user): RedirectResponse
    {
        abort_unless(Impersonation::canImpersonate($request->user(), $user), 403, "You can't log in as this user.");

        Impersonation::start($request->user(), $user);

        return $user->accessibleShops()->exists() ? redirect()->route('dashboard') : redirect()->route('my-bookings');
    }

    public function stop(): RedirectResponse
    {
        $target = Impersonation::stop();

        return $target ? redirect()->route('admin.users.show', $target) : redirect()->route('home');
    }
}
