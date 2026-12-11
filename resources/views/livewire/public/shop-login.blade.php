<?php

use App\Models\Shop;
use App\Models\User;
use App\Support\MainSite;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/** Log in (or create an account) on a shop's own website, in its template. */
new class extends Component {
    #[Locked]
    public Shop $shop;

    /** Path on this shop's site to go back to afterwards (checked in destination()). */
    #[Url]
    public string $return = '';

    #[Url(as: 'new')]
    public bool $creating = false;

    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public bool $remember = true;

    public function mount(Shop $shop): void
    {
        abort_unless($shop->is_published, 404);
        $this->shop = $shop;

        if (Auth::check()) {
            $this->redirect($this->destination());
        }
    }

    public function rendering($view): void
    {
        $view->layout('components.layouts.shop', ['shop' => $this->shop, 'site' => $this->shop->site(), 'preview' => false])
            ->title(($this->creating ? 'Create an account' : 'Log in').' – '.$this->shop->name);
    }

    public function login(): void
    {
        $this->validate(['email' => 'required|string|email', 'password' => 'required|string']);

        $key = Str::transliterate(Str::lower($this->email).'|'.request()->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            event(new Lockout(request()));
            throw ValidationException::withMessages(['email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key), 'minutes' => ceil(RateLimiter::availableIn($key) / 60)])]);
        }

        // Check the password without logging in yet: with two-factor login on, a code comes first.
        if (! Auth::validate(['email' => $this->email, 'password' => $this->password])) {
            RateLimiter::hit($key);
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($key);
        $user = Auth::getLastAttempted();

        if (\App\Support\TwoFactorLogin::start($user, $this->remember, $this->destination())) {
            $this->redirect(MainSite::route('two-factor.login'));

            return;
        }

        Auth::login($user, $this->remember);
        Session::regenerate();
        $this->redirect($this->destination());
    }

    public function register(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ], ['email.unique' => 'There is already an account with this email. Log in instead.']);

        event(new Registered($user = User::create(['name' => $validated['name'], 'email' => $validated['email'], 'password' => Hash::make($validated['password'])])));
        \App\Support\SignupAlerts::send($user, 'client', $this->shop);

        Auth::login($user, remember: true);
        Session::regenerate();
        $this->redirect($this->destination());
    }

    private function destination(): string
    {
        // Only paths on this shop's site, so the link can't send people anywhere else.
        $local = str_starts_with($this->return, '/') && ! str_starts_with($this->return, '//') && ! str_contains($this->return, '\\');

        return $local
            ? rtrim($this->shop->bookingUrl(), '/').$this->return
            : $this->shop->myBookingsUrl();
    }
}; ?>

@php
    $field = 'mt-1 block w-full rounded-(--site-radius) border border-(--site-border) bg-(--site-bg) px-3 py-2.5 text-sm text-(--site-text) placeholder:text-(--site-muted) focus:border-(--brand) focus:outline-none focus:ring-2 focus:ring-(--brand)/30';
    $label = 'block text-sm font-medium';
    $error = 'mt-1 text-sm text-red-600 dark:text-red-400';
@endphp

<div class="mx-auto max-w-md px-4 py-12 sm:py-16">
    <div class="rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6 shadow-sm sm:p-8">
        <h1 class="site-heading text-2xl font-bold">{{ $creating ? 'Create an account' : 'Log in' }}</h1>
        <p class="mt-1 text-sm text-(--site-muted)">
            {{ $creating ? 'Keep track of your appointments with '.$shop->name.' and book faster next time.' : 'See and manage your appointments with '.$shop->name.'.' }}
        </p>

        <form wire:submit="{{ $creating ? 'register' : 'login' }}" class="mt-6 space-y-4">
            @if ($creating)
                <div>
                    <label for="name" class="{{ $label }}">Full name</label>
                    <input id="name" wire:model="name" type="text" autocomplete="name" required class="{{ $field }}" />
                    @error('name') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
            @endif

            <div>
                <label for="email" class="{{ $label }}">Email</label>
                <input id="email" wire:model="email" type="email" autocomplete="email" required autofocus class="{{ $field }}" />
                @error('email') <p class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div>
                <div class="flex items-baseline justify-between gap-2">
                    <label for="password" class="{{ $label }}">Password</label>
                    @unless ($creating)
                        <a href="{{ MainSite::route('password.request') }}" class="text-xs text-(--site-muted) hover:text-(--site-text) hover:underline">Forgot your password?</a>
                    @endunless
                </div>
                <input id="password" wire:model="password" type="password" autocomplete="{{ $creating ? 'new-password' : 'current-password' }}" required class="{{ $field }}" />
                @error('password') <p class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            @if ($creating)
                <div>
                    <label for="password_confirmation" class="{{ $label }}">Confirm password</label>
                    <input id="password_confirmation" wire:model="password_confirmation" type="password" autocomplete="new-password" required class="{{ $field }}" />
                </div>
            @else
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="remember" class="rounded border-(--site-border) accent-(--brand)" /> Keep me logged in
                </label>
            @endif

            <button type="submit" class="w-full rounded-(--site-radius) bg-(--btn) px-4 py-3 text-sm font-semibold text-(--btn-fg) transition hover:opacity-90 disabled:opacity-60" wire:loading.attr="disabled">
                {{ $creating ? 'Create account' : 'Log in' }}
            </button>
            @if ($creating)
                <p class="text-center text-xs text-(--site-muted)">
                By creating an account you agree to {{ config('app.name') }}'s <a href="{{ \App\Support\MainSite::route('terms') }}" target="_blank" class="underline hover:text-(--site-text)">terms</a>
                and <a href="{{ \App\Support\MainSite::route('privacy') }}" target="_blank" class="underline hover:text-(--site-text)">privacy policy</a>.
            </p>
            @endif
        </form>

        <p class="mt-6 text-center text-sm text-(--site-muted)">
            @if ($creating)
                Already have an account? <button type="button" wire:click="$set('creating', false)" class="font-medium text-(--site-text) hover:underline">Log in</button>
            @else
                New here? <button type="button" wire:click="$set('creating', true)" class="font-medium text-(--site-text) hover:underline">Create an account</button>
            @endif
        </p>
    </div>

    {{-- Only true when the shop lets guests book (Settings → Booking: "Clients must log in to book"). --}}
    @if ($shop->require_login)
        <p class="mt-6 text-center text-sm text-(--site-muted)">{{ $shop->name }} asks clients to log in to book. It only takes a minute to create an account.</p>
    @else
        <p class="mt-6 text-center text-sm text-(--site-muted)">
            No account needed to book. <a href="{{ $shop->bookingUrl() }}#services" class="font-medium text-(--site-text) hover:underline">Book as a guest</a>
        </p>
    @endif
</div>
