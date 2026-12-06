{{-- On the shop's booking page, for a day with nothing free: join its waitlist. --}}
@php($dayLabel = \Carbon\Carbon::parse($date)->format('l j F'))
<div class="rounded-(--site-radius) border border-dashed border-(--site-border) p-6">
    @if ($joinedWaitlist)
        <div class="text-center">
            <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-(--brand) text-(--brand-fg)"><flux:icon.bell-alert class="size-6" /></div>
            <h3 class="site-heading mt-3 text-lg font-semibold">You're on the waitlist</h3>
            <p class="mt-1 text-sm text-(--site-muted)">If a time opens up on {{ $dayLabel }}, we'll email {{ $email }} straight away. Or pick another day above.</p>
        </div>
    @else
        <div class="text-center">
            <h3 class="site-heading text-lg font-semibold">{{ $dayLabel }} is fully booked</h3>
            <p class="mt-1 text-sm text-(--site-muted)">Join the waitlist and we'll email you if a time opens up{{ $this->selectedStaff ? ' with '.$this->selectedStaff->name : '' }}. Or pick another day above.</p>
        </div>
        <form wire:submit="joinWaitlist" class="mx-auto mt-5 max-w-md space-y-4">
            <flux:input wire:model="name" label="Name" autocomplete="name" required />
            <flux:input wire:model="email" type="email" label="Email" autocomplete="email" required />
            <button type="submit" class="w-full rounded-(--site-radius) bg-(--brand) px-4 py-3 text-sm font-semibold text-(--brand-fg) transition hover:opacity-90 disabled:opacity-60" wire:loading.attr="disabled" wire:target="joinWaitlist">
                Join the waitlist
            </button>
        </form>
    @endif
</div>
