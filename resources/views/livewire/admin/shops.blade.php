<?php

use App\Models\Shop;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.admin'), Title('Shops')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $state = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        $term = trim($this->search);

        return [
            'shops' => Shop::with('owner')
                ->withCount([
                    'staff as barbers_count' => fn ($q) => $q->bookable(),
                    'bookings as recent_bookings_count' => fn ($q) => $q->where('created_at', '>=', now()->subDays(30)),
                ])
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('slug', 'like', "%{$term}%")
                    ->orWhere('city', 'like', "%{$term}%")
                    ->orWhereHas('owner', fn ($o) => $o->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"))))
                ->when(array_key_exists($this->state, Shop::BILLING_STATES), fn ($q) => $q->inBillingState($this->state))
                ->latest()
                ->paginate(25),
        ];
    }
}; ?>

<div class="space-y-6">
    <flux:heading size="xl">Shops</flux:heading>

    <div class="flex flex-wrap gap-3">
        <div class="w-full sm:w-72">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Name, web address, town or owner" />
        </div>
        <div class="w-full sm:w-56">
            <flux:select wire:model.live="state">
                <flux:select.option value="">All shops</flux:select.option>
                @foreach (\App\Models\Shop::BILLING_STATES as $value => [$label])
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                <tr>
                    <th class="px-4 py-3">Shop</th>
                    <th class="px-4 py-3">Owner</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Barbers</th>
                    <th class="px-4 py-3 text-right">Bookings (30 days)</th>
                    <th class="px-4 py-3">Joined</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($shops as $shop)
                    <tr wire:key="shop-{{ $shop->id }}">
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.shops.show', $shop->id) }}" class="font-medium hover:underline" wire:navigate>{{ $shop->name }}</a>
                            <div class="text-xs text-zinc-500">{{ $shop->slug }}{{ $shop->city ? ' · '.$shop->city : '' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            {{ $shop->owner->name }}
                            <div class="text-xs text-zinc-500">{{ $shop->owner->email }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-1">
                                <x-admin.state-badge :shop="$shop" />
                                @unless ($shop->is_published)
                                    <flux:badge size="sm" color="zinc">Unpublished</flux:badge>
                                @endunless
                            </div>
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $shop->barbers_count }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $shop->recent_bookings_count }}</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $shop->created_at->format('j M Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-zinc-500">No shops match.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $shops->links() }}
</div>
