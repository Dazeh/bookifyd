<?php

use App\Support\TwoFactorLogin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/** After a right password, for people with two-factor login on: the code from their app, or a recovery code. */
new #[Layout('components.layouts.auth'), Title('Enter your code')] class extends Component {
    public string $code = '';

    public bool $recovery = false;

    public function mount(): void
    {
        if (! TwoFactorLogin::pending()) {
            $this->redirect(route('login'), navigate: true);
        }
    }

    public function verify(): void
    {
        $this->validate(['code' => 'required|string|max:40']);

        if (! $pending = TwoFactorLogin::pending()) {
            $this->redirect(route('login'), navigate: true);

            return;
        }

        $key = 'two-factor|'.$pending['user']->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key), 'minutes' => ceil(RateLimiter::availableIn($key) / 60)])]);
        }

        if (! $pending['user']->verifyTwoFactorCode($this->code)) {
            RateLimiter::hit($key);
            $this->reset('code');
            throw ValidationException::withMessages(['code' => $this->recovery ? "That recovery code isn't right, or has been used." : "That code isn't right. Check your app and try the latest one."]);
        }

        RateLimiter::clear($key);
        TwoFactorLogin::clear();
        Auth::login($pending['user'], $pending['remember']);
        Session::regenerate();

        $pending['redirect']
            ? $this->redirect($pending['redirect'])
            : $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }

    public function toggleRecovery(): void
    {
        $this->recovery = ! $this->recovery;
        $this->reset('code');
        $this->resetValidation();
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header
        :title="$recovery ? 'Use a recovery code' : 'Enter your code'"
        :description="$recovery ? 'Type one of the recovery codes you saved when you turned on two-factor login. Each one works once.' : 'Open your authenticator app and enter the 6-digit code for '.config('app.name').'.'" />

    <form wire:submit="verify" class="flex flex-col gap-6">
        @if ($recovery)
            <flux:input wire:model="code" label="Recovery code" autocomplete="off" autofocus placeholder="abcde-fghij" />
        @else
            <flux:input wire:model="code" label="Code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" autofocus placeholder="123456" />
        @endif

        <flux:button variant="primary" type="submit" class="w-full">Log in</flux:button>
    </form>

    <div class="space-x-1 text-center text-sm text-zinc-600 dark:text-zinc-400">
        <button type="button" wire:click="toggleRecovery" class="underline underline-offset-2 hover:text-zinc-900 dark:hover:text-white">
            {{ $recovery ? 'Use a code from my app instead' : "Can't use your app? Use a recovery code" }}
        </button>
    </div>
</div>
