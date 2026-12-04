<?php

use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('User')] class extends Component {
    #[Locked]
    public User $user;

    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public bool $verified = false;

    public function mount(User $user): void
    {
        $this->user = $user;
        $this->fillForm();
    }

    private function fillForm(): void
    {
        $this->name = $this->user->name;
        $this->email = $this->user->email;
        $this->phone = (string) $this->user->phone;
        $this->verified = (bool) $this->user->email_verified_at;
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($this->user->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'verified' => ['boolean'],
        ]);

        $this->user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?: null,
        ]);
        // Keep the original verification time when it stays verified.
        $this->user->email_verified_at = $validated['verified'] ? ($this->user->email_verified_at ?? now()) : null;

        $changed = array_keys($this->user->getDirty());
        $this->user->save();

        Log::info('Admin: edited user', ['admin_id' => auth()->id(), 'user_id' => $this->user->id, 'changed' => $changed]);
        Flux::toast($changed ? 'Saved.' : 'Nothing changed.', variant: 'success');
    }

    public function sendPasswordReset(): void
    {
        $status = Password::sendResetLink(['email' => $this->user->email]);

        Log::info('Admin: sent password reset', ['admin_id' => auth()->id(), 'user_id' => $this->user->id, 'status' => $status]);
        $status === Password::RESET_LINK_SENT
            ? Flux::toast("Password reset link sent to {$this->user->email}.", variant: 'success')
            : Flux::toast(__($status), variant: 'danger');
    }

    public function with(): array
    {
        return [
            'owned' => $this->user->ownedShops()->orderBy('name')->get(),
            'memberships' => $this->user->staffMemberships()->with('shop')->get(),
            'bookings' => $this->user->bookings()->with('shop', 'service', 'extras')->latest('starts_at')->take(10)->get(),
        ];
    }
}; ?>

<div class="max-w-4xl space-y-8">
    <div>
        <flux:link :href="route('admin.users')" wire:navigate class="text-sm">← All users</flux:link>
        <div class="mt-2 flex flex-wrap items-center gap-2">
            <flux:heading size="xl">{{ $user->name }}</flux:heading>
            @if ($user->is_admin)
                <flux:badge size="sm" color="red">Admin</flux:badge>
            @endif
        </div>
        <flux:subheading>Joined {{ $user->created_at->format('j F Y') }}</flux:subheading>
    </div>

    <div class="grid gap-8 lg:grid-cols-2">
        <section class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">Details</flux:heading>
            <form wire:submit="save" class="mt-4 space-y-4">
                <flux:input wire:model="name" label="Name" required />
                <flux:input wire:model="email" label="Email" type="email" required />
                <flux:input wire:model="phone" label="Phone" />
                <flux:switch wire:model="verified" label="Email verified" />
                <flux:button type="submit" variant="primary">Save</flux:button>
            </form>
        </section>

        <section class="space-y-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">Account</flux:heading>
            <div>
                <flux:heading>Password</flux:heading>
                <flux:text class="text-sm">Emails them a link to choose a new password. You never see or set it yourself.</flux:text>
                <flux:button class="mt-2" icon="envelope" wire:click="sendPasswordReset">Send password reset link</flux:button>
            </div>
            <div>
                <flux:heading>Platform admin</flux:heading>
                <flux:text class="text-sm">
                    {{ $user->is_admin ? 'Yes.' : 'No.' }} Change this from the server with
                    <code class="text-xs">php artisan admin:grant {{ $user->email }}{{ $user->is_admin ? ' --revoke' : '' }}</code>
                </flux:text>
            </div>
        </section>
    </div>

    <section>
        <flux:heading size="lg">Shops</flux:heading>
        <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @foreach ($owned as $shop)
                <a href="{{ route('admin.shops.show', $shop->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700/40" wire:navigate wire:key="own-{{ $shop->id }}">
                    <span class="font-medium">{{ $shop->name }}</span>
                    <span class="flex gap-1"><flux:badge size="sm">Owner</flux:badge><x-admin.state-badge :shop="$shop" /></span>
                </a>
            @endforeach
            @foreach ($memberships as $member)
                <a href="{{ route('admin.shops.show', $member->shop_id) }}" class="flex items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700/40" wire:navigate wire:key="staff-{{ $member->id }}">
                    <span class="font-medium">{{ $member->shop->name }}</span>
                    <span class="flex gap-1">
                        <flux:badge size="sm">{{ $member->isManager() ? 'Manager' : 'Staff' }}</flux:badge>
                        @unless ($member->is_active)
                            <flux:badge size="sm" color="zinc">Inactive</flux:badge>
                        @endunless
                    </span>
                </a>
            @endforeach
            @if ($owned->isEmpty() && $memberships->isEmpty())
                <div class="px-4 py-8 text-center text-sm text-zinc-500">Not part of any shop.</div>
            @endif
        </div>
    </section>

    <section>
        <flux:heading size="lg">Their bookings</flux:heading>
        <flux:text class="text-sm">The latest appointments they've booked as a client.</flux:text>
        <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @forelse ($bookings as $booking)
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm" wire:key="booking-{{ $booking->id }}">
                    <span>
                        <span class="font-medium">{{ $booking->serviceSummary() }}</span> at {{ $booking->shop->name }}
                        <span class="block text-xs text-zinc-500">{{ $booking->localStart()->format('D j M Y, H:i') }} · {{ $booking->reference }}</span>
                    </span>
                    <flux:badge size="sm" :color="$booking->status->color()">{{ $booking->status->label() }}</flux:badge>
                </div>
            @empty
                <div class="px-4 py-8 text-center text-sm text-zinc-500">No bookings.</div>
            @endforelse
        </div>
    </section>
</div>
