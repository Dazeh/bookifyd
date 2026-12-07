<?php

use App\Support\Totp;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/**
 * Two-factor login: after the password, a code from an authenticator app.
 * Off → (password) → scan the QR code → enter a code to confirm → save the recovery codes → on.
 */
new #[Title('Two-factor login')] class extends Component {
    public string $password = '';

    public string $code = '';

    /** Set up, waiting for the first code. */
    public bool $settingUp = false;

    /** Shown once, straight after turning on or making new ones. */
    public array $recoveryCodes = [];

    public function start(): void
    {
        $this->validate(['password' => ['required', 'string', 'current_password']]);

        Auth::user()->forceFill([
            'two_factor_secret' => Totp::newSecret(),
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
        ])->save();

        $this->reset('password');
        $this->settingUp = true;
    }

    public function confirm(): void
    {
        $this->validate(['code' => 'required|string']);
        $user = Auth::user();

        if (! $user->two_factor_secret || ! $user->verifyTwoFactorCode($this->code)) {
            $this->reset('code');
            throw ValidationException::withMessages(['code' => "That code isn't right. Enter the latest one from your app."]);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->recoveryCodes = $user->newRecoveryCodes();
        $this->reset('code', 'settingUp');
    }

    public function cancel(): void
    {
        Auth::user()->disableTwoFactor();
        $this->reset();
    }

    public function newCodes(): void
    {
        $this->validate(['password' => ['required', 'string', 'current_password']]);
        $this->recoveryCodes = Auth::user()->newRecoveryCodes();
        $this->reset('password');
    }

    public function turnOff(): void
    {
        $this->validate(['password' => ['required', 'string', 'current_password']]);
        Auth::user()->disableTwoFactor();
        $this->reset();
        \Flux\Flux::toast('Two-factor login is off.', variant: 'success');
    }

    public function with(): array
    {
        $user = Auth::user();

        return [
            'enabled' => $user->hasTwoFactor(),
            'secret' => $this->settingUp ? $user->two_factor_secret : null,
            'uri' => $this->settingUp && $user->two_factor_secret ? Totp::uri(config('app.name'), $user->email, $user->two_factor_secret) : null,
            'codesLeft' => count($user->two_factor_recovery_codes ?? []),
        ];
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-settings.layout heading="Two-factor login" subheading="Protect your account with a code from your phone as well as your password">
        <div class="my-6 w-full space-y-6">
            @if ($recoveryCodes)
                <flux:callout icon="key" variant="warning" heading="Save your recovery codes">
                    <flux:callout.text>
                        If you lose your phone, these let you log in. Each works once. Keep them somewhere safe, like a password manager.
                        They won't be shown again.
                    </flux:callout.text>
                </flux:callout>
                <div class="grid grid-cols-2 gap-2 rounded-xl bg-zinc-100 p-4 font-mono text-sm dark:bg-zinc-800" x-data>
                    @foreach ($recoveryCodes as $recovery)
                        <span>{{ $recovery }}</span>
                    @endforeach
                </div>
                <div class="flex gap-2">
                    @php($codesText = implode(PHP_EOL, $recoveryCodes))
                    <flux:button size="sm" icon="clipboard" data-codes="{{ $codesText }}" x-data x-on:click="navigator.clipboard.writeText($el.dataset.codes); $el.querySelector('[data-label]').textContent = 'Copied'">
                        <span data-label>Copy</span>
                    </flux:button>
                    <flux:button size="sm" variant="primary" wire:click="$set('recoveryCodes', [])">I've saved them</flux:button>
                </div>
            @elseif ($settingUp)
                <flux:text>
                    <strong>1.</strong> Scan this with an authenticator app, such as Google Authenticator, Microsoft Authenticator or 1Password.
                </flux:text>
                <div class="flex flex-wrap items-center gap-6">
                    <div wire:ignore x-data x-init="window.drawQr($el, @js($uri))" class="size-48 rounded-xl bg-white p-2" role="img" aria-label="QR code to add {{ config('app.name') }} to your authenticator app"></div>
                    <div class="text-sm">
                        <flux:text class="text-sm">Can't scan it? Enter this key instead:</flux:text>
                        <code class="mt-1 block font-mono text-sm tracking-wider select-all">{{ Totp::grouped($secret) }}</code>
                    </div>
                </div>
                <form wire:submit="confirm" class="space-y-4">
                    <flux:input wire:model="code" label="2. Enter the 6-digit code it shows" inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="max-w-48" />
                    <div class="flex gap-2">
                        <flux:button variant="primary" type="submit">Turn on</flux:button>
                        <flux:button variant="ghost" wire:click="cancel">Cancel</flux:button>
                    </div>
                </form>
            @elseif ($enabled)
                <flux:callout icon="shield-check" variant="success" heading="Two-factor login is on">
                    <flux:callout.text>
                        You'll be asked for a code from your app when you log in. {{ $codesLeft }} {{ Str::plural('recovery code', $codesLeft) }} left.
                    </flux:callout.text>
                </flux:callout>
                <form class="space-y-4" wire:submit="turnOff">
                    <flux:input wire:model="password" type="password" label="Your password" autocomplete="current-password" class="max-w-sm" />
                    <div class="flex flex-wrap gap-2">
                        <flux:button type="button" wire:click="newCodes">New recovery codes</flux:button>
                        <flux:button variant="danger" type="submit">Turn off</flux:button>
                    </div>
                </form>
            @else
                <flux:text>
                    With two-factor login on, logging in needs your password <em>and</em> a code from an app on your phone, so someone who learns
                    your password still can't get in. Recommended if you run a business{{ auth()->user()->is_admin ? ', and for admins' : '' }}.
                </flux:text>
                <form class="space-y-4" wire:submit="start">
                    <flux:input wire:model="password" type="password" label="Your password" autocomplete="current-password" class="max-w-sm" />
                    <flux:button variant="primary" type="submit">Set up two-factor login</flux:button>
                </form>
            @endif
        </div>
    </x-settings.layout>
</section>
