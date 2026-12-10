<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Staff;
use App\Support\CurrentShop;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Title('Bookings')] class extends Component {
    use WithPagination;

    #[Url(except: 'upcoming')]
    public string $when = 'upcoming';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $staffId = '';

    #[Url(except: '')]
    public string $search = '';

    /** Column to sort by; empty means the "when" filter's own order (soonest first for upcoming, latest first for past). */
    #[Url(except: '')]
    public string $sort = '';

    #[Url(except: 'asc')]
    public string $direction = 'asc';

    private const SORTS = ['starts_at', 'created_at', 'client', 'service', 'staff', 'price', 'status'];

    public function updated(): void
    {
        $this->resetPage();
    }

    /** Click a heading to sort by it; click again to flip the order. Dates and prices start newest/highest first. */
    public function sortBy(string $column): void
    {
        if (! in_array($column, self::SORTS, true)) {
            return;
        }

        if ($this->sort === $column) {
            $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sort = $column;
            $this->direction = in_array($column, ['created_at', 'price'], true) ? 'desc' : 'asc';
        }

        $this->resetPage();
    }

    public function with(): array
    {
        $shop = CurrentShop::getOrFail();
        $today = CarbonImmutable::now($shop->timezone)->startOfDay();
        $term = trim($this->search);
        $only = CurrentShop::onlyStaffId();   // staff who can only see their own

        $query = Booking::with('customer', 'service', 'extras', 'staff')
            ->where('shop_id', $shop->id)
            ->when($only !== null, fn ($q) => $q->where('staff_id', $only))
            ->when($this->when === 'upcoming', fn ($q) => $q->where('starts_at', '>=', now()))
            ->when($this->when === 'today', fn ($q) => $q->whereBetween('starts_at', [$today->utc(), $today->endOfDay()->utc()]))
            ->when($this->when === 'past', fn ($q) => $q->where('starts_at', '<', now()))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->staffId !== '', fn ($q) => $q->where('staff_id', $this->staffId))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('reference', 'like', "%{$term}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"))));

        $sort = in_array($this->sort, self::SORTS, true) ? $this->sort : null;
        $direction = $this->direction === 'desc' ? 'desc' : 'asc';

        match ($sort) {
            null => $query->orderBy('starts_at', in_array($this->when, ['upcoming', 'today'], true) ? 'asc' : 'desc'),
            'client' => $query->orderBy(Customer::select('name')->whereColumn('customers.id', 'bookings.customer_id'), $direction),
            'service' => $query->orderBy(Service::select('name')->whereColumn('services.id', 'bookings.service_id'), $direction),
            'staff' => $query->orderBy(Staff::select('name')->whereColumn('staff.id', 'bookings.staff_id'), $direction),
            default => $query->orderBy($sort, $direction),
        };
        $query->orderBy('bookings.id', $sort === null && in_array($this->when, ['upcoming', 'today'], true) ? 'asc' : 'desc');

        return [
            'shop' => $shop,
            'bookings' => $query->paginate(25),
            'staff' => $only === null ? $shop->staff : collect(),
        ];
    }
}; ?>

<div class="space-y-6">
    <flux:heading size="xl">Bookings</flux:heading>

    <div class="flex flex-wrap gap-3">
        <div class="w-full sm:w-64">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Client, phone or reference" />
        </div>
        <flux:select wire:model.live="when" class="sm:max-w-40">
            <flux:select.option value="upcoming">Upcoming</flux:select.option>
            <flux:select.option value="today">Today</flux:select.option>
            <flux:select.option value="past">Past</flux:select.option>
            <flux:select.option value="all">All</flux:select.option>
        </flux:select>
        <flux:select wire:model.live="status" class="sm:max-w-44">
            <flux:select.option value="">Any status</flux:select.option>
            @foreach (BookingStatus::cases() as $s)
                <flux:select.option :value="$s->value">{{ $s->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        @if ($staff->isNotEmpty())
            <flux:select wire:model.live="staffId" class="sm:max-w-44">
                <flux:select.option value="">Whole team</flux:select.option>
                @foreach ($staff as $member)
                    <flux:select.option :value="$member->id">{{ $member->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                <tr>
                    @php
                        // The column the list is in order by: the chosen one, or the date for the default order.
                        $activeSort = $sort ?: 'starts_at';
                        $activeDirection = $sort ? $direction : (in_array($when, ['upcoming', 'today'], true) ? 'asc' : 'desc');
                    @endphp
                    @foreach (['starts_at' => 'When', 'created_at' => 'Booked', 'client' => 'Client', 'service' => 'Service', 'staff' => 'With', 'price' => 'Price', 'status' => 'Status'] as $column => $heading)
                        <th class="px-4 py-3 {{ $column === 'price' ? 'text-right' : '' }}"
                            aria-sort="{{ $activeSort === $column ? ($activeDirection === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                            <button type="button" wire:click="sortBy('{{ $column }}')"
                                class="group inline-flex items-center gap-1 uppercase tracking-wide hover:text-zinc-800 dark:hover:text-zinc-200 {{ $activeSort === $column ? 'text-zinc-800 dark:text-zinc-200' : '' }}">
                                {{ $heading }}
                                @if ($activeSort === $column)
                                    <flux:icon :name="$activeDirection === 'asc' ? 'chevron-up' : 'chevron-down'" variant="micro" />
                                @else
                                    <flux:icon name="chevron-up-down" variant="micro" class="opacity-0 group-hover:opacity-60" />
                                @endif
                            </button>
                        </th>
                    @endforeach
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($bookings as $booking)
                    <tr wire:key="b-{{ $booking->id }}">
                        <td class="whitespace-nowrap px-4 py-3">{{ $booking->localStart()->format('D j M Y, H:i') }}</td>
                        @php($booked = $booking->created_at?->timezone($shop->timezone))
                        <td class="whitespace-nowrap px-4 py-3 text-zinc-500" @if ($booked) title="{{ $booked->format('l j F Y, H:i') }}" @endif>
                            {{ $booked ? $booked->format($booked->isSameYear(now($shop->timezone)) ? 'j M, H:i' : 'j M Y, H:i') : '—' }}
                        </td>
                        <td class="px-4 py-3">
                            <a href="{{ route('dashboard.customers.show', $booking->customer) }}" class="font-medium hover:underline" wire:navigate>{{ $booking->customer->name }}</a>
                            <div class="text-xs text-zinc-500">{{ $booking->customer->phone }}</div>
                        </td>
                        <td class="px-4 py-3">{{ $booking->serviceSummary() }}</td>
                        <td class="px-4 py-3">{{ $booking->staff->name }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                            {{ $shop->formatMoney($booking->price) }}
                            @if ($booking->deposit_paid_at)
                                <div class="text-xs text-green-600">{{ $shop->formatMoney($booking->deposit_amount) }} paid</div>
                            @endif
                            @if ($booking->voucher_amount > 0)
                                <div class="text-xs text-green-600">{{ $shop->formatMoney($booking->voucher_amount) }} by voucher</div>
                            @endif
                        </td>
                        <td class="px-4 py-3"><flux:badge size="sm" :color="$booking->status->color()">{{ $booking->status->label() }}</flux:badge></td>
                        <td class="px-4 py-3 text-right">
                            <flux:button size="xs" variant="ghost" :href="route('dashboard.calendar', ['date' => $booking->localStart()->format('Y-m-d')])" wire:navigate>Open</flux:button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-zinc-500">No bookings match.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $bookings->links() }}
</div>
