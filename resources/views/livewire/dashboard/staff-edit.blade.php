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
            'user_id' => $isOwner
                ? $this->staff->user_id
                : ($email ? User::where('email', $email)->value('id') : null),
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

<div class="space-y-10">
    <div>
        <flux:link :href="route('dashboard.staff')" wire:navigate class="text-sm">← Team</flux:link>
        <div class="mt-2 flex items-center gap-3">
            @if ($staff->avatarUrl())
                <img src="{{ $staff->avatarUrl() }}" alt="" class="size-12 rounded-full object-cover" />
            @else
                <span class="flex size-12 items-center justify-center rounded-full font-semibold text-white" style="background: {{ $color }}">{{ $staff->initials() }}</span>
            @endif
            <flux:heading size="xl">{{ $staff->name }}</flux:heading>
        </div>
    </div>

    <div class="grid gap-10 xl:grid-cols-2">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">Profile</flux:heading>
            @include('partials.staff-photo-field', ['currentUrl' => $staff->avatarUrl(), 'initials' => $staff->initials(), 'color' => $color, 'canRemove' => true])
            <flux:input wire:model="name" label="Name" required />
            <flux:input wire:model="title" label="Job title" />
            <flux:textarea wire:model="bio" label="Bio (shown on your website)" rows="2" />
            @include('partials.staff-social-fields')
            <div class="grid grid-cols-2 gap-4">
                <flux:input wire:model.live="color" type="color" label="Calendar colour" class="h-10" />
                <flux:select wire:model="role" label="Access" :disabled="$isOwner">
                    <flux:select.option value="staff">Staff – own diary & clients</flux:select.option>
                    <flux:select.option value="manager">Manager – full access</flux:select.option>
                </flux:select>
            </div>
            <flux:input wire:model="email" type="email" label="Login email" :disabled="$isOwner"
                :description="$staff->user_id ? 'Linked to an account – they can log in to the diary.' : 'When someone registers with this email, save again to link their account.'" />

            <flux:switch wire:model="is_bookable" label="Clients can book online" />
            @unless ($isOwner)
                <flux:switch wire:model="is_active" label="Active (shown in calendar)" />
            @endunless

            <flux:checkbox.group wire:model="serviceIds" label="Services offered">
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($services as $service)
                        <flux:checkbox :value="(string) $service->id" :label="$service->name" />
                    @endforeach
                </div>
            </flux:checkbox.group>

            <flux:button type="submit" variant="primary">Save</flux:button>
        </form>

        <div class="space-y-10">
            <section>
                <flux:heading size="lg">Working hours</flux:heading>
                <flux:subheading class="mb-4">When {{ $staff->name }} can be booked.</flux:subheading>
                <livewire:dashboard.hours-editor :staff-id="$staff->id" />
            </section>

            <section>
                <flux:heading size="lg">Time off</flux:heading>
                <flux:subheading class="mb-4">Holidays, sickness, training or a long lunch.</flux:subheading>
                <livewire:dashboard.time-off :staff-id="$staff->id" />
            </section>

            <section>
                <flux:heading size="lg">Calendar sync</flux:heading>
                <flux:subheading class="mb-4">Keep {{ $staff->name }}'s own calendar and their bookings in step.</flux:subheading>
                <livewire:dashboard.staff-calendar :staff-id="$staff->id" />
            </section>
        </div>
    </div>
</div>
