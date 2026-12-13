<?php

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth'), Title('Sign up')] class extends Component {
    /** 'customer' books appointments; 'business' runs a barbershop, salon or studio. */
    #[Url(as: 'type')]
    public string $account_type = '';

    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function mount(): void
    {
        if (! in_array($this->account_type, ['customer', 'business'], true)) {
            $this->account_type = '';
        }
    }

    public function chooseType(string $type): void
    {
        if (in_array($type, ['customer', 'business'], true)) {
            $this->account_type = $type;
        }
    }

    /**
     * Handle an incoming registration request.
     */
    public function register(): void
    {
        $this->validate(['account_type' => ['required', 'in:customer,business']], [
            'account_type.required' => 'Choose whether you are booking appointments or running a business.',
        ]);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        $validated['password'] = Hash::make($validated['password']);

        event(new Registered(($user = User::create($validated))));
        \App\Support\SignupAlerts::send($user, $this->account_type === 'business' ? 'business' : 'client');

        Auth::login($user);

        if ($this->account_type === 'business') {
            // Straight into step 2: setting up the shop.
            $this->redirectRoute('shop.create', navigate: true);

            return;
        }

        // Customers go back to whatever they were booking, or to the marketplace.
        $this->redirectIntended(default: route('explore', absolute: false), navigate: true);
    }
}; ?>

<div class="flex flex-col gap-6">
    @if ($account_type === '')
        <x-auth-header title="Create an account" description="How will you be using {{ config('app.name') }}?" />

        @error('account_type')
            <p class="text-center text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror

        <div class="flex flex-col gap-3">
            <button type="button" wire:click="chooseType('business')"
                class="flex items-start gap-4 rounded-xl border border-zinc-200 p-4 text-left transition hover:border-brand hover:bg-mist dark:border-zinc-700 dark:hover:border-brand-light dark:hover:bg-brand/10">
                <flux:icon.building-storefront class="mt-0.5 size-7 shrink-0 text-brand dark:text-brand-light" />
                <span>
                    <span class="block font-semibold">I run a business</span>
                    <span class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">A barbershop, salon or studio. I want to take bookings, manage my team and get paid deposits.</span>
                </span>
            </button>

            <button type="button" wire:click="chooseType('customer')"
                class="flex items-start gap-4 rounded-xl border border-zinc-200 p-4 text-left transition hover:border-brand hover:bg-mist dark:border-zinc-700 dark:hover:border-brand-light dark:hover:bg-brand/10">
                <flux:icon.calendar-days class="mt-0.5 size-7 shrink-0 text-brand dark:text-brand-light" />
                <span>
                    <span class="block font-semibold">I'm booking an appointment</span>
                    <span class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">I want to find a barber, salon or studio and book in.</span>
                </span>
            </button>
        </div>
    @else
        @if ($account_type === 'business')
            <x-auth-header title="Register your business" description="First, create your login. Next you'll set up your business, one step at a time." />
        @else
            <x-auth-header title="Create a customer account" description="Book appointments and keep track of them all in one place." />
        @endif

        <div class="flex items-center justify-between rounded-lg bg-zinc-100 px-3 py-2 text-sm dark:bg-zinc-800">
            <span class="flex items-center gap-2">
                @if ($account_type === 'business')
                    <flux:icon.building-storefront variant="mini" class="text-violet-500" />
                    Signing up as a <strong>business</strong>
                @else
                    <flux:icon.calendar-days variant="mini" class="text-violet-500" />
                    Signing up as a <strong>customer</strong>
                @endif
            </span>
            <button type="button" wire:click="$set('account_type', '')" class="text-violet-600 hover:underline dark:text-violet-400">Change</button>
        </div>

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form wire:submit="register" class="flex flex-col gap-6">
            <!-- Name -->
            <div class="grid gap-2">
                <flux:input wire:model="name" id="name" label="{{ $account_type === 'business' ? __('Your name') : __('Name') }}" type="text" name="name" required autofocus autocomplete="name" placeholder="Full name" />
            </div>

            <!-- Email Address -->
            <div class="grid gap-2">
                <flux:input wire:model="email" id="email" label="{{ __('Email address') }}" type="email" name="email" required autocomplete="email" placeholder="email@example.com" />
            </div>

            <!-- Password -->
            <div class="grid gap-2">
                <flux:input
                    wire:model="password"
                    id="password"
                    label="{{ __('Password') }}"
                    type="password"
                    name="password"
                    required
                    autocomplete="new-password"
                    placeholder="Password"
                />
            </div>

            <!-- Confirm Password -->
            <div class="grid gap-2">
                <flux:input
                    wire:model="password_confirmation"
                    id="password_confirmation"
                    label="{{ __('Confirm password') }}"
                    type="password"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    placeholder="Confirm password"
                />
            </div>

            <div class="space-y-3">
                <flux:button type="submit" variant="primary" class="w-full">
                    {{ $account_type === 'business' ? __('Continue to business details') : __('Create account') }}
                </flux:button>
                <p class="text-center text-xs text-zinc-500">
                    By continuing you agree to our <a href="{{ route('terms') }}" target="_blank" class="underline hover:text-zinc-800 dark:hover:text-white">terms</a>
                    and <a href="{{ route('privacy') }}" target="_blank" class="underline hover:text-zinc-800 dark:hover:text-white">privacy policy</a>.
                </p>
            </div>
        </form>
    @endif

    <div class="space-x-1 text-center text-sm text-zinc-600 dark:text-zinc-400">
        Already have an account?
        <x-text-link href="{{ route('login') }}">Log in</x-text-link>
    </div>
</div>
