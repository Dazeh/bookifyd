<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('My bookings')] class extends Component {
    public function with(): array
    {
        $base = fn () => Auth::user()->bookings()->with('shop', 'service', 'extras', 'staff');

        return [
            'upcoming' => $base()->where('starts_at', '>=', now())->whereIn('status', ['confirmed', 'pending_payment'])->orderBy('starts_at')->get(),
            'past' => $base()->where(fn ($q) => $q->where('starts_at', '<', now())->orWhereNotIn('status', ['confirmed', 'pending_payment']))->orderByDesc('starts_at')->limit(30)->get(),
        ];
    }
}; ?>

<div class="mx-auto max-w-3xl">
    <flux:heading size="xl">My bookings</flux:heading>
    <flux:subheading>Appointments you've booked with any business.</flux:subheading>

    <h2 class="mt-8 mb-3 font-semibold">Upcoming</h2>
    <div class="space-y-3">
        @forelse ($upcoming as $booking)
            @include('partials.customer-booking-row', ['booking' => $booking])
        @empty
            <div class="rounded-xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700">
                <p class="text-zinc-500">No upcoming appointments.</p>
                <flux:button class="mt-4" variant="primary" :href="route('explore')" wire:navigate>Find a salon</flux:button>
            </div>
        @endforelse
    </div>

    @if ($past->isNotEmpty())
        <h2 class="mt-10 mb-3 font-semibold">Past & cancelled</h2>
        <div class="space-y-3">
            @foreach ($past as $booking)
                @include('partials.customer-booking-row', ['booking' => $booking])
            @endforeach
        </div>
    @endif
</div>
