<?php

use App\Enums\BookingStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Notifications\BookingConfirmed;
use Flux\Flux;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.admin'), Title('Bookings')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function resendConfirmation(int $id): void
    {
        $booking = Booking::with('customer', 'shop')->findOrFail($id);

        if (! $booking->customer?->email || ! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Completed], true)) {
            Flux::toast("This booking can't be re-sent: it has no email address, or it isn't confirmed.", variant: 'danger');

            return;
        }

        $booking->customer->notify(new BookingConfirmed($booking));
        ActivityLog::record('admin.resent_confirmation', "Re-sent the confirmation for booking {$booking->reference} to {$booking->customer->email}", $booking->shop);
        Flux::toast("Confirmation re-sent to {$booking->customer->email}.", variant: 'success');
    }

    public function with(): array
    {
        $term = trim($this->search);
        $digits = preg_replace('/\D+/', '', $term);

        return [
            'bookings' => $term === '' ? null : Booking::with('shop:id,name,slug,timezone,currency', 'customer', 'service', 'extras', 'staff:id,name')
                ->where(fn ($q) => $q
                    ->where('reference', strtoupper($term))
                    ->orWhereHas('customer', fn ($c) => $c
                        ->where('email', 'like', "%{$term}%")
                        ->orWhere('name', 'like', "%{$term}%")
                        ->when(strlen($digits) >= 6, fn ($c) => $c->orWhereRaw("REPLACE(REPLACE(phone, ' ', ''), '+', '') like ?", ['%'.ltrim($digits, '0').'%']))))
                ->latest('starts_at')
                ->paginate(25),
        ];
    }
}; ?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl">Bookings</flux:heading>
        <flux:subheading>Find any booking on the platform by its reference, or the client's name, email or phone.</flux:subheading>
    </div>

    <div class="w-full sm:w-96">
        <flux:input wire:model.live.debounce.400ms="search" icon="magnifying-glass" placeholder="e.g. BFGOCPB0, sam@example.com or 07700 900123" autofocus />
    </div>

    @if ($bookings === null)
        <div class="rounded-xl border border-dashed border-zinc-300 px-4 py-12 text-center text-sm text-zinc-500 dark:border-zinc-600">
            Type a reference, name, email or phone number to search.
        </div>
    @else
        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                    <tr>
                        <th class="px-4 py-3">Reference</th>
                        <th class="px-4 py-3">When</th>
                        <th class="px-4 py-3">Client</th>
                        <th class="px-4 py-3">Shop</th>
                        <th class="px-4 py-3">Service</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @forelse ($bookings as $booking)
                        <tr wire:key="booking-{{ $booking->id }}">
                            <td class="px-4 py-3 font-mono text-xs">{{ $booking->reference }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $booking->localStart()->format('D j M Y, H:i') }}</td>
                            <td class="px-4 py-3">
                                {{ $booking->customer?->name }}
                                <span class="block text-xs text-zinc-500">{{ $booking->customer?->email }}{{ $booking->customer?->phone ? ' · '.$booking->customer->phone : '' }}</span>
                            </td>
                            <td class="px-4 py-3"><flux:link :href="route('admin.shops.show', $booking->shop_id)" wire:navigate>{{ $booking->shop->name }}</flux:link></td>
                            <td class="px-4 py-3">{{ $booking->serviceSummary() }} <span class="block text-xs text-zinc-500">with {{ $booking->staff?->name }}</span></td>
                            <td class="px-4 py-3"><flux:badge size="sm">{{ $booking->status->label() }}</flux:badge></td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <flux:dropdown align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Actions" />
                                    <flux:menu>
                                        <flux:menu.item icon="envelope" wire:click="resendConfirmation({{ $booking->id }})">Re-send confirmation</flux:menu.item>
                                        <flux:menu.item icon="arrow-top-right-on-square" :href="$booking->manageUrl()" target="_blank">Client's booking page</flux:menu.item>
                                        <flux:menu.item icon="envelope-open" :href="route('admin.emails', ['booking' => $booking->id])" wire:navigate>Emails about it</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-zinc-500">No bookings match "{{ $search }}".</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $bookings->links() }}
    @endif
</div>
