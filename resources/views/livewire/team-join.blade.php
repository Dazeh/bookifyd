<?php

use App\Models\Staff;
use App\Models\User;
use App\Support\CurrentShop;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/**
 * A team member's invite link (see Staff::inviteUrl). The signed URL is checked when the page
 * opens; Livewire's later requests don't carry it, so the staff id is locked here and
 * everything is checked again before linking.
 */
new #[Layout('components.layouts.auth')] #[Title('Join your team')] class extends Component {
    #[Locked]
    public int $staffId;

    /** The fingerprint from the signed link, kept for Livewire's later requests. */
    #[Locked]
    public ?string $fingerprint = null;

    public string $name = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function mount(Staff $staff): void
    {
        $this->staffId = $staff->id;
        $this->fingerprint = request()->query('for');
        $this->name = $staff->name;

        // Already in: straight to the diary.
        if ($this->state() === 'linked-to-you') {
            $this->enter();

            return;
        }

        // Back from logging in with the invited email: nothing left to ask.
        if ($this->state() === 'join' && strtolower(Auth::user()->email) === strtolower($staff->email)) {
            $this->link(Auth::user());

            return;
        }

        // Signing in comes back here afterwards.
        if (! Auth::check()) {
            session()->put('url.intended', request()->fullUrl());
        }
    }

    #[Computed]
    public function staff(): ?Staff
    {
        return Staff::with('shop')->find($this->staffId);
    }

    /**
     * expired: removed, inactive or their email changed since the invite · used: someone else's login is linked ·
     * linked-to-you · join (signed in) · login (account exists for the email) · register
     */
    public function state(): string
    {
        $staff = $this->staff;

        if (! $staff || ! $staff->is_active || ! $staff->email || ! hash_equals($staff->inviteFingerprint(), (string) $this->fingerprint)) {
            return 'expired';
        }

        if ($staff->user_id) {
            return $staff->user_id === Auth::id() ? 'linked-to-you' : 'used';
        }

        if (Auth::check()) {
            return 'join';
        }

        return User::where('email', $staff->email)->exists() ? 'login' : 'register';
    }

    /** Signed in already: link this login to the team member. */
    public function join(): void
    {
        abort_unless($this->state() === 'join', 403);

        $this->link(Auth::user());
    }

    /** New to the platform: make their login with the invited email, already confirmed by the link. */
    public function register(): void
    {
        abort_unless($this->state() === 'register', 403);

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = DB::transaction(function () {
            $user = User::create(['name' => $this->name, 'email' => strtolower($this->staff->email), 'password' => Hash::make($this->password)]);
            $user->forceFill(['email_verified_at' => now()])->save();

            return $user;
        });

        event(new Registered($user));
        \App\Support\SignupAlerts::send($user, 'team', $this->staff->shop);
        Auth::login($user);
        session()->regenerate();

        $this->link($user);
    }

    private function link(User $user): void
    {
        $staff = $this->staff;

        // Linked only if nobody beat them to it.
        $linked = Staff::whereKey($staff->id)->whereNull('user_id')
            // The diary links logins by email, so the team member's email becomes the one they log in with.
            ->update(['user_id' => $user->id, 'email' => strtolower($user->email)]);
        abort_unless($linked, 403, 'This invite has already been used.');

        $this->enter();
    }

    private function enter(): void
    {
        CurrentShop::set($this->staff->shop);
        session()->forget('url.intended');
        session()->flash('status', "Welcome to {$this->staff->shop->name}!");

        $this->redirectRoute('dashboard', navigate: true);
    }

    public function with(): array
    {
        return ['state' => $this->state()];
    }
}; ?>

<div class="flex flex-col gap-6">
    @if ($state === 'expired')
        <x-auth-header title="This invite has expired" description="Ask whoever added you to send a new one from their Team page." />
    @elseif ($state === 'used')
        <x-auth-header title="This invite has already been used" description="Someone has already set up a login for it." />
        <flux:button :href="route('login')" variant="primary" class="w-full">Log in</flux:button>
    @else
        <x-auth-header :title="'Join '.$this->staff->shop->name" :description="'You\'ve been added to the team on '.config('app.name').'.'" />

        @if ($state === 'join')
            <flux:text class="text-center">
                You're signed in as <strong>{{ auth()->user()->email }}</strong>. Join with this login?
            </flux:text>
            <flux:button wire:click="join" variant="primary" class="w-full">Join {{ $this->staff->shop->name }}</flux:button>
            <form method="POST" action="{{ route('logout') }}" class="text-center text-sm">
                @csrf
                <button type="submit" class="text-zinc-500 underline hover:text-zinc-800 dark:hover:text-white">Use a different login</button>
            </form>
        @elseif ($state === 'login')
            <flux:text class="text-center">
                You already have a {{ config('app.name') }} login with <strong>{{ $this->staff->email }}</strong>. Log in and you'll be added to the team.
            </flux:text>
            <flux:button :href="route('login')" variant="primary" class="w-full">Log in to join</flux:button>
        @else
            <form wire:submit="register" class="flex flex-col gap-5">
                <flux:input wire:model="name" label="Your name" required autocomplete="name" />
                <flux:input :value="$this->staff->email" label="Email address" type="email" readonly disabled description="This is the email you'll log in with." />
                <flux:input wire:model="password" label="Choose a password" type="password" required autocomplete="new-password" viewable />
                <flux:input wire:model="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" viewable />
                <flux:button type="submit" variant="primary" class="w-full">Create login and join</flux:button>
            </form>
        @endif
    @endif
</div>
