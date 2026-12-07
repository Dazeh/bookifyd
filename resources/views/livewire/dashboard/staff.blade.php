<?php

use App\Livewire\Concerns\EditsStaffProfile;
use App\Models\Staff;
use App\Models\User;
use App\Support\CurrentShop;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Team')] class extends Component {
    use EditsStaffProfile;

    public bool $showNew = false;
    public string $name = '';
    public string $email = '';
    public string $title = '';
    public bool $allServices = true;
    public bool $invite = true;

    /** Whether staff (not managers) can see everyone's bookings and clients. */
    public bool $staffSeeAll = false;

    public function mount(): void
    {
        $this->staffSeeAll = $this->shop->staff_see_all_bookings;
    }

    public function updatedStaffSeeAll(bool $value): void
    {
        $this->shop->forceFill(['staff_see_all_bookings' => $value])->save();
        \Flux\Flux::toast(variant: 'success', text: $value
            ? "Staff can now see the whole team's bookings and clients."
            : 'Staff now see only their own bookings and clients.');
    }

    public const COLORS = ['#6366f1', '#ec4899', '#f59e0b', '#10b981', '#06b6d4', '#8b5cf6', '#ef4444', '#84cc16'];

    #[Computed]
    public function shop()
    {
        return CurrentShop::getOrFail();
    }

    public function create(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'title' => ['nullable', 'string', 'max:80'],
            ...$this->profileRules(),
        ], $this->profileMessages());

        $count = $this->shop->staff()->count();
        $email = $this->email ? strtolower($this->email) : null;

        $staff = $this->shop->staff()->create([
            'name' => $this->name,
            'email' => $email,
            'title' => $this->title ?: null,
            'color' => self::COLORS[$count % count(self::COLORS)],
            'sort_order' => $count,
            // If they already have an account, link it so they can log in to the diary.
            'user_id' => $email ? User::where('email', $email)->value('id') : null,
            ...$this->socialColumns(),
        ]);

        if ($this->photo) {
            $staff->replaceAvatar($this->photo);
        }

        if ($this->allServices) {
            $staff->services()->sync($this->shop->services()->pluck('id'));
        }

        // Email them a link to set up their login (or, if they already have one, to see the diary).
        if ($this->invite && $email && $staff->user_id !== auth()->id()) {
            $staff->sendInvite();
            session()->flash('status', "Invite sent to {$email}.");
        }

        $this->redirectRoute('dashboard.staff.edit', $staff, navigate: true);
    }

    public function with(): array
    {
        return [
            'staff' => $this->shop->staff()->withCount('services')->with('user')->get(),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <flux:heading size="xl">Team</flux:heading>
            <flux:subheading>Everyone who can be booked, and who can log in to the diary.</flux:subheading>
            @if (\App\Support\CurrentShop::getOrFail()->billingState() !== 'free'
                && ($billingPrices = rescue(fn () => app(\App\Services\BillingService::class)->pricesFor(\App\Support\CurrentShop::getOrFail()), report: true)))
                <flux:text class="mt-2 text-sm">
                    Your plan includes {{ config('billing.included_barbers') }} bookable {{ Str::plural('team member', config('billing.included_barbers')) }}.
                    Each extra one is {{ \App\Support\Money::format($billingPrices['extra'], $billingPrices['currency']) }}/month, charged only for the days they're on the team.
                </flux:text>
            @endif
        </div>
        <flux:button variant="primary" icon="plus" wire:click="$set('showNew', true)">Add team member</flux:button>
    </div>

    <div class="rounded-xl border border-zinc-200 bg-white px-5 py-4 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:switch wire:model.live="staffSeeAll" label="Staff can see the whole team's bookings"
            description="Off: team members with Staff access only see their own appointments and clients. Managers always see everything." />
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @forelse ($staff as $member)
            <a href="{{ route('dashboard.staff.edit', $member) }}" wire:navigate wire:key="s-{{ $member->id }}"
                class="flex items-center gap-4 rounded-xl border border-zinc-200 p-4 hover:border-zinc-400 dark:border-zinc-700 {{ $member->is_active ? '' : 'opacity-50' }}">
                <x-staff-avatar :staff="$member" class="size-12" />
                <div class="min-w-0 flex-1">
                    <div class="font-medium">{{ $member->name }}</div>
                    <div class="text-sm text-zinc-500">{{ $member->title ?: 'Team member' }} · {{ $member->services_count }} services</div>
                    <div class="mt-1 flex flex-wrap gap-1">
                        @if ($member->isManager()) <flux:badge size="sm" color="violet">Manager</flux:badge> @endif
                        @if ($member->user_id) <flux:badge size="sm" color="green">Can log in</flux:badge> @endif
                        @if ($member->invitePending()) <flux:badge size="sm" color="sky" icon="envelope">Invited</flux:badge> @endif
                        @unless ($member->is_active) <flux:badge size="sm">Inactive</flux:badge> @endunless
                        @if ($member->is_active && ! $member->is_bookable) <flux:badge size="sm" color="amber">Not bookable online</flux:badge> @endif
                    </div>
                </div>
            </a>
        @empty
            <p class="text-zinc-500">No team members yet.</p>
        @endforelse
    </div>

    <flux:modal wire:model.self="showNew" class="w-full max-w-lg">
        <form wire:submit="create" class="space-y-4">
            <flux:heading size="lg">Add team member</flux:heading>
            @include('partials.staff-photo-field')
            <flux:input wire:model="name" label="Name" required />
            <flux:input wire:model="title" label="Job title" placeholder="e.g. Senior Barber" />
            <flux:input wire:model.live.blur="email" label="Email (optional)" type="email" description="Lets them log in to see their diary." />
            @if (filled($email))
                <flux:checkbox wire:model="invite" label="Email them an invite to set up their login" />
            @endif
            @include('partials.staff-social-fields')
            <flux:checkbox wire:model="allServices" label="Offers all current services" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Add</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
