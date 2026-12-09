<?php

use App\Enums\BookingStatus;
use App\Models\Customer;
use App\Support\CurrentShop;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Title('Clients')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public bool $showNew = false;
    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $notes = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $shop = CurrentShop::getOrFail();
        abort_if(CurrentShop::onlyStaffId() !== null, 403, 'Add new clients by booking them in.');

        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255', 'unique:customers,email,NULL,id,shop_id,'.$shop->id],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $data['email'] = $data['email'] ? strtolower($data['email']) : null;
        $customer = $shop->customers()->create($data);

        $this->redirectRoute('dashboard.customers.show', $customer, navigate: true);
    }

    public function with(): array
    {
        $shop = CurrentShop::getOrFail();
        $term = trim($this->search);
        $counted = [BookingStatus::Completed->value, BookingStatus::Confirmed->value];
        $only = CurrentShop::onlyStaffId();   // staff who can only see their own clients
        $mine = fn ($q) => $only !== null ? $q->where('staff_id', $only) : $q;

        return [
            'canAdd' => $only === null,
            'canImport' => CurrentShop::canManage(),
            'customers' => Customer::where('shop_id', $shop->id)
                ->when($only !== null, fn ($q) => $q->whereHas('bookings', fn ($b) => $b->where('staff_id', $only)))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")))
                ->withCount(['bookings as visits_count' => fn ($q) => $mine($q)->whereIn('status', $counted)->where('starts_at', '<', now())])
                ->withCount(['bookings as no_shows_count' => fn ($q) => $mine($q)->where('status', BookingStatus::NoShow)])
                ->withMax(['bookings as last_visit' => fn ($q) => $mine($q)->whereIn('status', $counted)->where('starts_at', '<', now())], 'starts_at')
                ->withMin(['bookings as next_visit' => fn ($q) => $mine($q)->where('status', BookingStatus::Confirmed)->where('starts_at', '>=', now())], 'starts_at')
                ->orderBy('name')
                ->paginate(30),
            'tz' => $shop->timezone,
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex items-center justify-between">
        <flux:heading size="xl">Clients</flux:heading>
        @if ($canAdd)
            <div class="flex gap-2">
                @if ($canImport)
                    <flux:button icon="arrow-up-tray" :href="route('dashboard.import')" wire:navigate>Import</flux:button>
                @endif
                <flux:button variant="primary" icon="plus" wire:click="$set('showNew', true)">Add client</flux:button>
            </div>
        @endif
    </div>

    <div class="max-w-sm">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search name, email or phone" />
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                <tr>
                    <th class="px-4 py-3">Name</th>
                    <th class="px-4 py-3">Contact</th>
                    <th class="px-4 py-3 text-right">Visits</th>
                    <th class="px-4 py-3">Last visit</th>
                    <th class="px-4 py-3">Next booking</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($customers as $customer)
                    <tr wire:key="c-{{ $customer->id }}" class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                        <td class="px-4 py-3">
                            <a href="{{ route('dashboard.customers.show', $customer) }}" class="font-medium hover:underline" wire:navigate>{{ $customer->name }}</a>
                            @if ($customer->no_shows_count)
                                <flux:badge size="sm" color="red" class="ml-1" title="Didn't turn up {{ $customer->no_shows_count }} {{ Str::plural('time', $customer->no_shows_count) }}">{{ $customer->no_shows_count }} no-show{{ $customer->no_shows_count > 1 ? 's' : '' }}</flux:badge>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-zinc-500">{{ $customer->phone }}<div class="text-xs">{{ $customer->email }}</div></td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $customer->visits_count }}</td>
                        <td class="px-4 py-3">{{ $customer->last_visit ? \Carbon\Carbon::parse($customer->last_visit)->setTimezone($tz)->format('j M Y') : '–' }}</td>
                        <td class="px-4 py-3">{{ $customer->next_visit ? \Carbon\Carbon::parse($customer->next_visit)->setTimezone($tz)->format('D j M, H:i') : '–' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-zinc-500">No clients yet. They're added automatically when someone books.
                        @if ($canImport)
                            You can also <a href="{{ route('dashboard.import') }}" class="underline" wire:navigate>import them</a> from another system.
                        @endif</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $customers->links() }}

    @if ($canAdd)
    <flux:modal wire:model.self="showNew" class="w-full max-w-md">
        <form wire:submit="create" class="space-y-4">
            <flux:heading size="lg">Add client</flux:heading>
            <flux:input wire:model="name" label="Name" required />
            <flux:input wire:model="phone" label="Phone" type="tel" />
            <flux:input wire:model="email" label="Email" type="email" />
            <flux:textarea wire:model="notes" label="Notes" rows="3" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>
    @endif
</div>
