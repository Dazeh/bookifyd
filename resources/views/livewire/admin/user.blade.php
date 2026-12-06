<?php

use App\Models\User;
use Flux\Flux;
use App\Models\ActivityLog;
use App\Models\EmailLog;
use App\Support\Impersonation;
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
    public string $role = 'owner';
    public string $confirmEmail = '';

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
        $this->role = $this->user->admin_role === 'support' ? 'support' : 'owner';
    }

    private function ownerOnly(): void
    {
        abort_unless(auth()->user()->isAdminOwner(), 403, 'Only owner admins can do this.');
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

        if ($changed) {
            ActivityLog::record('admin.user_edited', 'Edited account: '.implode(', ', array_map(fn ($f) => str_replace('_', ' ', $f), $changed)), user: $this->user);
        }
        Flux::toast($changed ? 'Saved.' : 'Nothing changed.', variant: 'success');
    }

    public function sendPasswordReset(): void
    {
        $status = Password::sendResetLink(['email' => $this->user->email]);

        ActivityLog::record('admin.password_reset', 'Sent a password reset link', user: $this->user);
        $status === Password::RESET_LINK_SENT
            ? Flux::toast("Password reset link sent to {$this->user->email}.", variant: 'success')
            : Flux::toast(__($status), variant: 'danger');
    }

    /** Switch another admin between owner and support. */
    public function saveRole(): void
    {
        $this->ownerOnly();
        abort_unless($this->user->is_admin && $this->user->id !== auth()->id(), 403);
        $this->validate(['role' => 'required|in:owner,support']);

        $this->user->forceFill(['admin_role' => $this->role === 'support' ? 'support' : null])->save();
        ActivityLog::record('admin.role_changed', 'Admin role set to '.$this->user->adminRoleLabel(), user: $this->user);
        Flux::toast('Role saved.', variant: 'success');
    }

    /** Everything we hold about them, as a JSON download (a subject access request). */
    public function exportData()
    {
        $this->ownerOnly();
        $user = $this->user;

        $data = [
            'exported_at' => now()->toIso8601String(),
            'account' => $user->only('id', 'name', 'email', 'phone', 'created_at', 'email_verified_at', 'email_opt_out_at'),
            'shops_owned' => $user->ownedShops()->get(['id', 'name', 'slug', 'phone', 'email', 'address_line1', 'address_line2', 'city', 'postcode', 'created_at'])->toArray(),
            'team_memberships' => $user->staffMemberships()->with('shop:id,name')->get()
                ->map(fn ($s) => ['shop' => $s->shop?->name, 'name' => $s->name, 'email' => $s->email, 'title' => $s->title, 'bio' => $s->bio, 'role' => $s->role, 'active' => $s->is_active])->all(),
            'client_records' => $user->customerProfiles()->with('shop:id,name')->get()
                ->map(fn ($c) => ['shop' => $c->shop?->name, 'name' => $c->name, 'email' => $c->email, 'phone' => $c->phone, 'created_at' => $c->created_at])->all(),
            'bookings' => $user->bookings()->with('shop:id,name,timezone,currency', 'service', 'extras', 'staff:id,name')->get()
                ->map(fn ($b) => [
                    'reference' => $b->reference, 'shop' => $b->shop->name, 'service' => $b->serviceSummary(), 'with' => $b->staff?->name,
                    'starts_at' => $b->localStart()->toIso8601String(), 'status' => $b->status->value, 'price' => $b->price,
                    'notes' => $b->customer_notes, 'booked_at' => $b->created_at,
                ])->all(),
            'emails_sent' => EmailLog::where('notifiable_type', $user::class)->where('notifiable_id', $user->id)
                ->orWhere('to', $user->email)->get(['created_at', 'subject', 'status'])->toArray(),
        ];

        ActivityLog::record('admin.data_export', 'Downloaded their data (access request)', user: $user);

        return response()->streamDownload(
            fn () => print(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            'data-'.str($user->email)->slug().'-'.now()->format('Y-m-d').'.json',
            ['Content-Type' => 'application/json'],
        );
    }

    /** Delete the account (an erasure request). Booking records stay with the businesses, who control them. */
    public function deleteAccount()
    {
        $this->ownerOnly();
        abort_if($this->user->is_admin, 403, "Admins can't be deleted here.");

        if ($this->user->ownedShops()->exists()) {
            $this->addError('confirmEmail', 'They own a shop. Close or transfer the shop first.');

            return;
        }
        if (strtolower(trim($this->confirmEmail)) !== strtolower($this->user->email)) {
            $this->addError('confirmEmail', 'Type their email address exactly to confirm.');

            return;
        }

        $email = $this->user->email;
        ActivityLog::record('admin.user_deleted', "Deleted the account of {$this->user->name} ({$email})");
        $this->user->delete();

        session()->flash('status', "Deleted $email.");

        return $this->redirectRoute('admin.users', navigate: true);
    }

    public function with(): array
    {
        return [
            'owned' => $this->user->ownedShops()->orderBy('name')->get(),
            'memberships' => $this->user->staffMemberships()->with('shop')->get(),
            'bookings' => $this->user->bookings()->with('shop', 'service', 'extras')->latest('starts_at')->take(10)->get(),
            'emails' => EmailLog::where(fn ($q) => $q->where('notifiable_type', $this->user::class)->where('notifiable_id', $this->user->id))
                ->orWhere('to', $this->user->email)->latest('id')->take(8)->get(),
            'activity' => ActivityLog::with('actor:id,name')->where('user_id', $this->user->id)->latest('id')->take(15)->get(),
            'isOwnerAdmin' => auth()->user()->isAdminOwner(),
            'canImpersonate' => Impersonation::canImpersonate(auth()->user(), $this->user),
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
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:subheading>Joined {{ $user->created_at->format('j F Y') }}{{ $user->email_opt_out_at ? ' · unsubscribed from updates' : '' }}</flux:subheading>
            @if ($canImpersonate)
                <form method="POST" action="{{ route('admin.impersonate', $user) }}">
                    @csrf
                    <flux:button type="submit" variant="primary" icon="user-circle">Log in as {{ Str::before($user->name, ' ') }}</flux:button>
                </form>
            @endif
        </div>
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
                    {{ $user->is_admin ? 'Yes: '.$user->adminRoleLabel().'.' : 'No.' }} Give or take away admin access from the server with
                    <code class="text-xs">php artisan admin:grant {{ $user->email }}{{ $user->is_admin ? ' --revoke' : '' }}</code>
                </flux:text>
                @if ($user->is_admin && $isOwnerAdmin && $user->id !== auth()->id())
                    <form wire:submit="saveRole" class="mt-3 flex items-end gap-2">
                        <flux:select wire:model="role" label="Admin role" class="w-56">
                            <flux:select.option value="owner">Owner: everything</flux:select.option>
                            <flux:select.option value="support">Support: no prices, settings or money</flux:select.option>
                        </flux:select>
                        <flux:button type="submit">Save</flux:button>
                    </form>
                @endif
            </div>
            @if ($isOwnerAdmin)
                <div>
                    <flux:heading>Their data</flux:heading>
                    <flux:text class="text-sm">For a request to see or delete their information (see the privacy policy). Logged.</flux:text>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <flux:button icon="arrow-down-tray" wire:click="exportData">Download their data</flux:button>
                        @unless ($user->is_admin)
                            <flux:modal.trigger name="delete-account">
                                <flux:button variant="danger" icon="trash">Delete account</flux:button>
                            </flux:modal.trigger>
                        @endunless
                    </div>
                </div>
            @endif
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

    <div class="grid gap-8 lg:grid-cols-2">
        <section>
            <div class="flex items-center justify-between">
                <flux:heading size="lg">Emails</flux:heading>
                <flux:link :href="route('admin.emails', ['search' => $user->email])" wire:navigate class="text-sm">All</flux:link>
            </div>
            <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @forelse ($emails as $email)
                    <div class="flex items-center justify-between gap-3 px-4 py-3 text-sm" wire:key="email-{{ $email->id }}">
                        <span>{{ $email->subject ?: $email->typeLabel() }} <span class="block text-xs text-zinc-500">{{ $email->created_at->format('j M Y, H:i') }}</span></span>
                        <flux:badge size="sm" :color="$email->status === 'failed' ? 'red' : 'green'">{{ ucfirst($email->status) }}</flux:badge>
                    </div>
                @empty
                    <div class="px-4 py-6 text-center text-sm text-zinc-500">No emails logged.</div>
                @endforelse
            </div>

            <flux:heading size="lg" class="mt-8">Activity</flux:heading>
            <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @forelse ($activity as $entry)
                    <div class="px-4 py-3 text-sm" wire:key="act-{{ $entry->id }}">
                        {{ $entry->description }}
                        <span class="block text-xs text-zinc-500">{{ $entry->created_at->format('j M Y, H:i') }} · {{ $entry->actorLabel() }}</span>
                    </div>
                @empty
                    <div class="px-4 py-6 text-center text-sm text-zinc-500">Nothing recorded.</div>
                @endforelse
            </div>
        </section>

        <livewire:admin.notes :user-id="$user->id" :key="'notes-user-'.$user->id" />
    </div>

    <flux:modal name="delete-account" class="w-full max-w-md">
        <form wire:submit="deleteAccount" class="space-y-6">
            <div>
                <flux:heading size="lg">Delete {{ $user->name }}'s account?</flux:heading>
                <flux:text class="mt-2">
                    Their login and profile are deleted for good. Bookings they made stay with each business (the business controls those records), no longer
                    linked to an account. Download their data first if they asked for a copy.
                </flux:text>
            </div>
            <flux:input wire:model="confirmEmail" label="Type their email to confirm" :placeholder="$user->email" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Delete account</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
