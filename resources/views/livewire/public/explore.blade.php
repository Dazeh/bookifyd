<?php

use App\Models\Shop;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.public')] #[Title('Find a barber or salon')] class extends Component {
    use WithPagination;

    #[Url]
    public string $q = '';

    #[Url(except: '')]
    public string $type = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        $term = trim($this->q);

        return [
            'shops' => Shop::published()
                ->when($term !== '', fn ($query) => $query->where(fn ($w) => $w
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('city', 'like', "%{$term}%")
                    ->orWhere('postcode', 'like', str_replace(' ', '', $term).'%')
                    ->orWhere('postcode', 'like', "{$term}%")))
                ->when($this->type !== '', fn ($query) => $query->where('business_type', $this->type))
                ->orderBy('name')
                ->paginate(12),
        ];
    }
}; ?>

<div class="mx-auto max-w-6xl px-4 py-10">
    <h1 class="text-3xl font-bold">Find a barber or salon</h1>

    <div class="mt-6 flex flex-col gap-3 sm:flex-row">
        <div class="flex-1">
            <flux:input wire:model.live.debounce.300ms="q" icon="magnifying-glass" placeholder="Shop name, town or postcode" />
        </div>
        <flux:select wire:model.live="type" class="sm:max-w-48">
            <flux:select.option value="">All types</flux:select.option>
            @foreach (Shop::BUSINESS_TYPES as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($shops as $shop)
            <div wire:key="shop-{{ $shop->id }}">@include('partials.shop-card', ['shop' => $shop])</div>
        @empty
            <p class="col-span-full py-12 text-center text-zinc-500">No businesses found{{ $q ? ' for "'.$q.'"' : '' }}.</p>
        @endforelse
    </div>

    <div class="mt-8">{{ $shops->links() }}</div>
</div>
