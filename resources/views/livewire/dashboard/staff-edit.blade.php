<?php

use App\Livewire\Concerns\EditsStaffProfile;
use App\Models\Staff;
use App\Models\User;
use App\Support\CurrentShop;
use Flux\Flux;
use Livewire\Volt\Component;

new class extends Component {
    use EditsStaffProfile;

    public Staff $staff;

    public string $name = '';
    public string $email = '';
    public string $title = '';
    public string $bio = '';
    public string $color = '#6366f1';
    public string $role = 'staff';
    public bool $is_active = true;
    public bool $is_bookable = true;
    public bool $daily_email = true;
    public array $serviceIds = [];

    public function mount(Staff $staff): void
    {
        abort_unless($staff->shop_id === CurrentShop::getOrFail()->id, 404);

        $this->staff = $staff;
        $this->name = $staff->name;
        $this->email = (string) $staff->email;
        $this->title = (string) $staff->title;
        $this->bio = (string) $staff->bio;
        $this->color = $staff->color;
        $this->role = $staff->role;
        $this->is_active = $staff->is_active;
        $this->is_bookable = $staff->is_bookable;
        $this->daily_email = $staff->daily_email;
        $this->instagram = (string) $staff->instagram_url;
        $this->tiktok = (string) $staff->tiktok_url;
        $this->facebook = (string) $staff->facebook_url;
        $this->serviceIds = $staff->services()->pluck('services.id')->map(fn ($id) => (string) $id)->all();
    }

    public function rendering($view): void
    {
        $view->title($this->staff->name);
    }

    public function save(): void
    {
        $shop = CurrentShop::getOrFail();
        abort_unless($this->staff->shop_id === $shop->id, 404);

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'title' => ['nullable', 'string', 'max:80'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'role' => ['required', 'in:staff,manager'],
            ...$this->profileRules(),
        ], $this->profileMessages());

        $email = $this->email ? strtolower($this->email) : null;
        $isOwner = $this->staff->user_id && $this->staff->user_id === $shop->owner_id;

        $this->staff->update([
            'name' => $this->name,
            'email' => $email,
            'title' => $this->title ?: null,
            'bio' => $this->bio ?: null,
            'color' => $this->color,
            'role' => $isOwner ? 'manager' : $this->role,
            'is_active' => $isOwner ? true : $this->is_active,
            'is_bookable' => $this->is_bookable,
            'daily_email' => $this->daily_email,
            'user_id' => $isOwner
                ? $this->staff->user_id
                : ($email ? User::where('email', $email)->value('id') : null),
            // A new email makes any earlier invite link stop working.
            'invited_at' => $email === $this->staff->email ? $this->staff->invited_at : null,
            ...$this->socialColumns(),
        ]);

        if ($this->photo) {
            $this->staff->replaceAvatar($this->photo);
            $this->photo = null;
        }

        // Show links the way they were saved (a handle becomes a full link).
        $this->instagram = (string) $this->staff->instagram_url;
        $this->tiktok = (string) $this->staff->tiktok_url;
        $this->facebook = (string) $this->staff->facebook_url;

        $this->staff->services()->sync(
            $shop->services()->whereIn('id', array_map('intval', $this->serviceIds))->pluck('id')
        );

        Flux::toast(variant: 'success', text: 'Saved.');
    }

    /** Email them a link to set up their login. */
    public function sendInvite(): void
    {
        abort_unless($this->staff->shop_id === CurrentShop::getOrFail()->id, 404);

        if (! $this->staff->email || $this->staff->email !== strtolower($this->email)) {
            $this->addError('email', 'Save their email first, then send the invite.');

            return;
        }

        if ($this->staff->invited_at?->gt(now()->subMinute())) {
            Flux::toast(text: 'Invite already sent. Give it a minute to arrive.');

            return;
        }

        $this->staff->sendInvite();
        Flux::toast(variant: 'success', text: "Invite sent to {$this->staff->email}.");
    }

    public function removePhoto(): void
    {
        abort_unless($this->staff->shop_id === CurrentShop::getOrFail()->id, 404);

        $this->staff->replaceAvatar(null);
        $this->photo = null;
        Flux::toast(text: 'Picture removed.');
    }

    public function with(): array
    {
        return [
            'services' => CurrentShop::getOrFail()->services()->get(),
            'isOwner' => $this->staff->user_id && $this->staff->user_id === CurrentShop::getOrFail()->owner_id,
        ];
    }
}; ?>

@php
    $card = 'overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900';
    $cardHead = 'border-b border-zinc-200 px-5 py-4 dark:border-zinc-700';
    $swatches = ['#6366f1', '#8b5cf6', '#ec4899', '#ef4444', '#f59e0b', '#84cc16', '#10b981', '#06b6d4', '#3b82f6', '#64748b'];
    $allServiceIds = $services->pluck('id')->map(fn ($id) => (string) $id)->values();
@endphp

<div class="space-y-6">
    @if (session('status'))
        <flux:callout variant="success" icon="envelope" :heading="session('status')" />
    @endif

    {{-- Who they are, at a glance --}}
    <div>
        <flux:link :href="route('dashboard.staff')" wire:navigate class="text-sm">← Team</flux:link>
        <div class="mt-3 flex flex-wrap items-center gap-4">
            <x-staff-avatar :staff="$staff" :color="$color" class="size-16 text-xl" />
            <div class="min-w-0 flex-1">
                <flux:heading size="xl" class="truncate">{{ $staff->name }}</flux:heading>
                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                    <flux:text class="mr-1">{{ $staff->title ?: 'Team member' }}</flux:text>
                    @if ($isOwner)
                        <flux:badge size="sm" color="violet">Owner</flux:badge>
                    @elseif ($staff->isManager())
                        <flux:badge size="sm" color="violet">Manager</flux:badge>
                    @endif
                    @if ($staff->user_id)
                        <flux:badge size="sm" color="green" icon="check-circle">Can log in</flux:badge>
                    @elseif ($staff->invitePending())
                        <flux:badge size="sm" color="sky" icon="envelope">Invited</flux:badge>
                    @endif
                    @unless ($staff->is_active)
                        <flux:badge size="sm">Inactive</flux:badge>
                    @endunless
                    @if ($staff->is_active && ! $staff->is_bookable)
                        <flux:badge size="sm" color="amber">Not bookable online</flux:badge>
                    @endif
                </div>
            </div>
            <flux:button :href="route('dashboard.calendar')" wire:navigate icon="calendar-days" variant="ghost">Calendar</flux:button>
        </div>
    </div>

    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,26rem)]">
        {{-- Details: one form, saved together --}}
        <form wire:submit="save" class="space-y-6">
            <section class="{{ $card }}">
                <div class="{{ $cardHead }}">
                    <flux:heading size="lg">Profile</flux:heading>
                    <flux:text class="mt-1 text-sm">How {{ $staff->name }} appears on your website and booking page.</flux:text>
                </div>
                <div class="space-y-5 p-5">
                    @include('partials.staff-photo-field', ['currentUrl' => $staff->avatarUrl(), 'initials' => $staff->initials(), 'color' => $color, 'canRemove' => true])
                    <div class="grid gap-5 sm:grid-cols-2">
                        <flux:input wire:model="name" label="Name" required />
                        <flux:input wire:model="title" label="Job title" placeholder="e.g. Senior Barber" />
                    </div>
                    <flux:textarea wire:model="bio" label="Bio" description="A line or two about them, shown on your website." rows="3" />
                    @include('partials.staff-social-fields')
                </div>
            </section>

            <section class="{{ $card }}">
                <div class="{{ $cardHead }}">
                    <flux:heading size="lg">Login &amp; access</flux:heading>
                    <flux:text class="mt-1 text-sm">What they can see when they log in to the diary.</flux:text>
                </div>
                <div class="space-y-5 p-5">
                    <flux:radio.group wire:model="role" variant="cards" class="grid gap-3 sm:grid-cols-2" :disabled="$isOwner">
                        <flux:radio value="staff" label="Staff" description="Their own diary and clients." />
                        <flux:radio value="manager" label="Manager" description="Everything: diary, clients, team and settings." />
                    </flux:radio.group>

                    <div class="space-y-3">
                        <flux:input wire:model="email" type="email" label="Login email" :disabled="$isOwner" icon="envelope"
                            :description="$isOwner ? 'The owner\'s login.' : ($staff->user_id ? 'Linked to their login.' : 'We\'ll email them a link to set up their login.')" />
                        @if (! $staff->user_id && $staff->email)
                            <div class="flex flex-wrap items-center gap-3 rounded-lg bg-zinc-50 px-4 py-3 dark:bg-zinc-800/60">
                                <flux:icon.paper-airplane class="size-5 text-zinc-400" />
                                <flux:text class="flex-1 text-sm">
                                    @if ($staff->invited_at)
                                        Invite sent {{ $staff->invited_at->diffForHumans() }}{{ $staff->invited_at->lt(now()->subDays(\App\Models\Staff::INVITE_DAYS)) ? ', now expired' : '' }}. Not accepted yet.
                                    @else
                                        They can't log in yet.
                                    @endif
                                </flux:text>
                                <flux:button size="sm" wire:click="sendInvite">{{ $staff->invited_at ? 'Resend invite' : 'Send invite' }}</flux:button>
                            </div>
                        @endif
                    </div>

                    <div class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                        <div class="px-4 py-3">
                            <flux:switch wire:model="is_bookable" label="Clients can book online" description="Off: you can still add their appointments in the calendar." />
                        </div>
                        <div class="px-4 py-3">
                            <flux:switch wire:model="daily_email" label="Morning email of the day's bookings" description="From 7am on days they have bookings, to their login email." />
                        </div>
                        @unless ($isOwner)
                            <div class="px-4 py-3">
                                <flux:switch wire:model="is_active" label="Active" description="Off: hidden from the calendar and can't log in. Their past bookings are kept." />
                            </div>
                        @endunless
                    </div>

                    <div>
                        <flux:label>Calendar colour</flux:label>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            @foreach ($swatches as $swatch)
                                <button type="button" wire:click="$set('color', '{{ $swatch }}')" title="{{ $swatch }}"
                                    class="size-8 rounded-full ring-offset-2 transition hover:scale-110 dark:ring-offset-zinc-900 {{ strtolower($color) === $swatch ? 'ring-2 ring-zinc-900 dark:ring-white' : '' }}"
                                    style="background: {{ $swatch }}"><span class="sr-only">{{ $swatch }}</span></button>
                            @endforeach
                            <label class="relative flex size-8 cursor-pointer items-center justify-center rounded-full border border-dashed border-zinc-300 text-zinc-500 hover:border-zinc-500 dark:border-zinc-600 {{ in_array(strtolower($color), $swatches, true) ? '' : 'ring-2 ring-zinc-900 ring-offset-2 dark:ring-white dark:ring-offset-zinc-900' }}"
                                title="Pick any colour" @unless (in_array(strtolower($color), $swatches, true)) style="background: {{ $color }}" @endunless>
                                <flux:icon.plus variant="micro" @class(['text-white' => ! in_array(strtolower($color), $swatches, true)]) />
                                <input type="color" wire:model.live="color" class="absolute inset-0 size-full cursor-pointer opacity-0" />
                            </label>
                        </div>
                    </div>
                </div>
            </section>

            <section class="{{ $card }}" x-data>
                <div class="{{ $cardHead }} flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <flux:heading size="lg">Services</flux:heading>
                        <flux:text class="mt-1 text-sm">What clients can book with {{ $staff->name }}: <span x-text="$wire.serviceIds.length"></span> of {{ $services->count() }}.</flux:text>
                    </div>
                    @if ($services->count() > 1)
                        <div class="flex gap-1">
                            <flux:button size="xs" variant="ghost" x-on:click="$wire.serviceIds = {{ $allServiceIds->toJson() }}">All</flux:button>
                            <flux:button size="xs" variant="ghost" x-on:click="$wire.serviceIds = []">None</flux:button>
                        </div>
                    @endif
                </div>
                <div class="p-5">
                    @if ($services->isEmpty())
                        <flux:text>No services yet. <flux:link :href="route('dashboard.services')" wire:navigate>Add your services</flux:link> first.</flux:text>
                    @else
                        <flux:checkbox.group wire:model="serviceIds" variant="cards" class="grid gap-2 sm:grid-cols-2">
                            @foreach ($services as $service)
                                <flux:checkbox :value="(string) $service->id" :label="$service->name" :description="$service->duration_minutes.' min'" indicator="start" />
                            @endforeach
                        </flux:checkbox.group>
                    @endif
                </div>
            </section>

            {{-- Always within reach on a long page; above the phone tab bar. --}}
            <div class="sticky bottom-24 z-10 flex items-center justify-end gap-3 rounded-xl border border-zinc-200 bg-white/90 px-4 py-3 shadow-sm backdrop-blur lg:bottom-4 dark:border-zinc-700 dark:bg-zinc-900/90">
                <flux:text class="mr-auto hidden text-sm sm:block" wire:dirty>You have unsaved changes.</flux:text>
                <flux:button type="submit" variant="primary">Save changes</flux:button>
            </div>
        </form>

        {{-- Availability: each saves on its own --}}
        <div class="space-y-6">
            <section class="{{ $card }}">
                <div class="{{ $cardHead }}">
                    <flux:heading size="lg">Working hours</flux:heading>
                    <flux:text class="mt-1 text-sm">When {{ $staff->name }} can be booked.</flux:text>
                </div>
                <div class="p-5">
                    <livewire:dashboard.hours-editor :staff-id="$staff->id" />
                </div>
            </section>

            <section class="{{ $card }}">
                <div class="{{ $cardHead }}">
                    <flux:heading size="lg">Time off</flux:heading>
                    <flux:text class="mt-1 text-sm">Holidays, sickness, training or a long lunch.</flux:text>
                </div>
                <div class="p-5">
                    <livewire:dashboard.time-off :staff-id="$staff->id" />
                </div>
            </section>

            <section class="{{ $card }}">
                <div class="{{ $cardHead }}">
                    <flux:heading size="lg">Calendar sync</flux:heading>
                    <flux:text class="mt-1 text-sm">Keep {{ $staff->name }}'s own calendar and their bookings in step.</flux:text>
                </div>
                <div class="p-5">
                    <livewire:dashboard.staff-calendar :staff-id="$staff->id" />
                </div>
            </section>
        </div>
    </div>
</div>
