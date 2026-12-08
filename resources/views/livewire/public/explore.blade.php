<?php

use App\Models\Shop;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.public')] class extends Component {
    use WithPagination;

    /** Shop name, town, postcode or a service ("gel manicure", "skin fade"). */
    #[Url]
    public string $q = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(as: 'open', except: false)]
    public bool $openToday = false;

    #[Url(except: 'name')]
    public string $sort = 'name';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('q', 'type', 'openToday', 'sort');
        $this->resetPage();
    }

    /** Search text, opening and sort, without the type: shared by the results and the type counts. */
    private function filtered()
    {
        $term = trim($this->q);

        return Shop::listed()
            ->when($term !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('name', 'like', "%{$term}%")
                ->orWhere('city', 'like', "%{$term}%")
                ->orWhere('postcode', 'like', str_replace(' ', '', $term).'%')
                ->orWhere('postcode', 'like', "{$term}%")
                ->orWhereHas('services', fn ($s) => $s->where('is_active', true)->where('name', 'like', "%{$term}%"))))
            // Shop opening hours use 0 = Sunday … 6 = Saturday.
            ->when($this->openToday, fn ($query) => $query->whereHas('openingHours', fn ($h) => $h->where('day_of_week', now('Europe/London')->dayOfWeek)));
    }

    /**
     * Each business type's page (?type=nail_salon) is its own page for search engines, with its own title.
     * Searches, filters, sorting and later pages point back to it, so they aren't indexed as copies.
     */
    public function rendering($view): void
    {
        $plural = \App\Models\BusinessType::plurals()[$this->type] ?? null;
        $app = config('app.name');

        $view->title($plural ? "$plural – book online" : 'Explore local businesses')
            ->layoutData([
                // The main Explore page's title and description can be changed in Admin → Settings.
                'fullTitle' => $plural ? null : (config('seo.explore_title') ?: null),
                'description' => $plural
                    ? "Find $plural near you and book online with $app. See prices, opening hours and reviews, and book any hour."
                    : (config('seo.explore_description') ?: "Find barbers, hair and nail salons, beauty studios and personal trainers near you, and book online with $app."),
                'canonical' => \App\Support\MainSite::route('explore', $plural ? ['type' => $this->type] : []),
            ]);
    }

    public function with(): array
    {
        $type = array_key_exists($this->type, \App\Models\BusinessType::names()) ? $this->type : '';

        return [
            'shops' => $this->filtered()
                ->when($type !== '', fn ($query) => $query->where('business_type', $type))
                ->withAvg('reviews', 'rating')->withCount('reviews')
                ->when($this->sort === 'newest', fn ($query) => $query->latest())
                // Top rated: shops with a few reviews first (one 5-star review shouldn't top the list), then by rating.
                ->when($this->sort === 'rating', fn ($query) => $query->orderByRaw('case when reviews_count >= 3 then 1 else 0 end desc')
                    ->orderByDesc('reviews_avg_rating')->orderByDesc('reviews_count'))
                ->orderBy('name')
                ->paginate(12),
            'counts' => $this->filtered()->toBase()->selectRaw('business_type, count(*) as total')->groupBy('business_type')->pluck('total', 'business_type'),
            'filtering' => trim($this->q) !== '' || $type !== '' || $this->openToday || $this->sort !== 'name',
        ];
    }
}; ?>

@php
    $chip = 'inline-flex items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-sm font-medium transition';
    $on = 'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900';
    $off = 'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200';
@endphp

<div class="mx-auto max-w-6xl px-4 py-10">
    <h1 class="text-3xl font-bold tracking-tight">Find somewhere to book</h1>
    <p class="mt-1 text-zinc-500">Barbers, salons and local professionals. Book online in a few taps.</p>

    <div class="mt-6">
        <flux:input wire:model.live.debounce.300ms="q" icon="magnifying-glass" placeholder="Business name, town, postcode or a service like “gel manicure”" clearable />
    </div>

    {{-- Business type --}}
    <div class="mt-4 flex flex-wrap gap-2" role="group" aria-label="Type of business">
        <button type="button" wire:click="$set('type', '')" @class([$chip, $type === '' ? $on : $off]) aria-pressed="{{ $type === '' ? 'true' : 'false' }}">
            All <span class="opacity-60">{{ $counts->sum() }}</span>
        </button>
        @foreach (\App\Models\BusinessType::names() as $value => $label)
            <button type="button" wire:click="$set('type', '{{ $value }}')" wire:key="type-{{ $value }}"
                @class([$chip, $type === $value ? $on : $off]) aria-pressed="{{ $type === $value ? 'true' : 'false' }}">
                {{ $label }} <span class="opacity-60">{{ $counts[$value] ?? 0 }}</span>
            </button>
        @endforeach
    </div>

    {{-- More filters --}}
    <div class="mt-4 flex flex-wrap items-center justify-between gap-4 border-b border-zinc-200 pb-4 dark:border-zinc-800">
        <div class="flex flex-wrap items-center gap-4">
            <flux:switch wire:model.live="openToday" label="Open today" align="left" />
            @if ($filtering)
                <button type="button" wire:click="clearFilters" class="text-sm font-medium text-zinc-500 hover:text-zinc-900 dark:hover:text-white">Clear filters</button>
            @endif
        </div>
        <div class="flex items-center gap-3">
            <span class="text-sm text-zinc-500">{{ $shops->total() }} {{ Str::plural('result', $shops->total()) }}</span>
            <flux:select wire:model.live="sort" size="sm" class="w-36">
                <flux:select.option value="name">Name A–Z</flux:select.option>
                <flux:select.option value="rating">Top rated</flux:select.option>
                <flux:select.option value="newest">Newest</flux:select.option>
            </flux:select>
        </div>
    </div>

    <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($shops as $shop)
            <div wire:key="shop-{{ $shop->id }}">@include('partials.shop-card', ['shop' => $shop])</div>
        @empty
            <div class="col-span-full rounded-2xl border border-dashed border-zinc-300 py-14 text-center dark:border-zinc-700">
                <p class="text-zinc-500">No businesses match{{ $q ? ' "'.$q.'"' : '' }}{{ $type ? ' in '.Str::lower(\App\Models\BusinessType::plurals()[$type] ?? '') : '' }}{{ $openToday ? ' that are open today' : '' }}.</p>
                @if ($filtering)
                    <flux:button class="mt-4" size="sm" wire:click="clearFilters">Clear filters</flux:button>
                @endif
            </div>
        @endforelse
    </div>

    <div class="mt-8">{{ $shops->links() }}</div>
</div>
