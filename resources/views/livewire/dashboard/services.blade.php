<?php

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Support\CurrentShop;
use App\Support\Money;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;
use App\Support\ImageUpload;
use Illuminate\Support\Facades\Storage;

new #[Title('Services')] class extends Component {
    use WithFileUploads;

    /** The page's tabs: key => [label, icon]. */
    public const TABS = [
        'services' => ['Services', 'scissors'],
        'packages' => ['Packages', 'ticket'],
        'products' => ['Products', 'shopping-bag'],
        'memberships' => ['Memberships', 'arrow-path-rounded-square'],
    ];

    #[Url]
    public string $tab = 'services';

    /** How many of each the tabs show. */
    #[Computed]
    public function counts(): array
    {
        return [
            'services' => $this->shop->services()->count(),
            'packages' => $this->shop->packages()->count(),
            'products' => $this->shop->products()->count(),
            'memberships' => $this->shop->membershipPlans()->count(),
        ];
    }

    /** Something was added on another tab: refresh the counts. */
    #[\Livewire\Attributes\On('services-changed')]
    public function refreshCounts(): void
    {
        unset($this->counts);
    }

    public function updatedTab(): void
    {
        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'services';
        }
    }

    /** Example photos of the service being edited (public-disk paths, in order). */
    public array $photos = [];

    /** Photos being uploaded right now. */
    public array $photoUploads = [];

    /** Photos uploaded since the form opened; removed again if the form is never saved. */
    public array $freshPhotos = [];

    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public string $description = '';
    public ?int $categoryId = null;
    public int $duration = 30;
    public int $buffer = 0;
    public string $price = '';
    /** How the price shows: 'fixed' (£25), 'from' (from £25) or 'tbc' (Price TBC, no price up front). */
    public string $priceShow = 'fixed';
    public bool $active = true;
    public array $staffIds = [];
    /** Services suggested as extras when this one is booked. */
    public array $addOnIds = [];

    /** For the service's own page on the website: a longer write-up, what's included (one a line) and questions. */
    public string $details = '';
    public string $included = '';
    public array $faq = [];
    public bool $addOnOnly = false;

    public bool $showCategory = false;
    public ?int $editingCategoryId = null;
    public string $categoryName = '';

    #[Computed]
    public function shop()
    {
        return CurrentShop::getOrFail();
    }

    #[Computed]
    public function categories()
    {
        return $this->shop->serviceCategories()->with(['services' => fn ($q) => $q->withCount(['staff', 'addOns'])])->get();
    }

    #[Computed]
    public function uncategorised()
    {
        return $this->shop->services()->whereNull('service_category_id')->withCount(['staff', 'addOns'])->get();
    }

    #[Computed]
    public function staff()
    {
        return $this->shop->staff()->where('is_active', true)->get();
    }

    /** Every other service in the shop, which can be suggested as an extra. */
    #[Computed]
    public function addOnChoices()
    {
        return $this->shop->services()->orderBy('name')->get()
            ->reject(fn (Service $service) => $service->id === $this->editingId)
            ->values();
    }

    /** The add-on choices grouped by category, in the shop's category order (no category last). */
    #[Computed]
    public function addOnGroups()
    {
        $order = $this->categories->pluck('id')->flip();

        return $this->addOnChoices
            ->groupBy(fn (Service $service) => (int) $service->service_category_id)
            ->sortBy(fn ($services, $categoryId) => $categoryId ? ($order[$categoryId] ?? PHP_INT_MAX - 1) : PHP_INT_MAX)
            ->map(fn ($services, $categoryId) => [
                'id' => $categoryId ?: null,
                'name' => $categoryId ? ($this->categories->firstWhere('id', $categoryId)?->name ?? 'Other') : 'Other',
                'ids' => $services->map(fn ($s) => (string) $s->id)->all(),
                'services' => $services,
            ]);
    }

    /** Tick every service in a category as an add-on, or untick them all if they're all ticked already. */
    public function toggleAddOnGroup(int $categoryId): void
    {
        $group = $this->addOnGroups->first(fn ($g) => (int) $g['id'] === $categoryId);
        if (! $group) {
            return;
        }

        $selected = array_map('strval', $this->addOnIds);
        $this->addOnIds = array_diff($group['ids'], $selected)
            ? array_values(array_unique([...$selected, ...$group['ids']]))
            : array_values(array_diff($selected, $group['ids']));
    }

    public function create(?int $categoryId = null): void
    {
        $this->resetErrorBag();
        $this->discardFreshPhotos();
        $this->reset('editingId', 'name', 'description', 'buffer', 'price', 'priceShow', 'addOnIds', 'addOnOnly', 'photos', 'details', 'included', 'faq');
        unset($this->addOnChoices, $this->addOnGroups);
        $this->duration = 30;
        $this->active = true;
        $this->categoryId = $categoryId;
        $this->staffIds = $this->staff->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->showForm = true;
    }

    /** Most questions a service's page can have. */
    public const MAX_FAQ = 8;

    public function addQuestion(): void
    {
        if (count($this->faq) < self::MAX_FAQ) {
            $this->faq[] = ['question' => '', 'answer' => ''];
        }
    }

    public function removeQuestion(int $index): void
    {
        array_splice($this->faq, $index, 1);
    }

    public function edit(int $id): void
    {
        $service = $this->findService($id);
        $this->resetErrorBag();
        $this->discardFreshPhotos();
        $this->photos = $service->photos ?? [];
        $this->editingId = $service->id;
        $this->name = $service->name;
        $this->description = (string) $service->description;
        $this->details = (string) $service->details;
        $this->included = implode("\n", $service->includedItems());
        $this->faq = $service->faqItems();
        $this->categoryId = $service->service_category_id;
        $this->duration = $service->duration_minutes;
        $this->buffer = $service->buffer_minutes;
        $this->price = Money::toMajor($service->price);
        $this->priceShow = $service->price_tbc ? 'tbc' : ($service->price_from ? 'from' : 'fixed');
        $this->active = $service->is_active;
        $this->staffIds = $service->staff()->pluck('staff.id')->map(fn ($id) => (string) $id)->all();
        $this->addOnIds = $service->addOns()->pluck('services.id')->map(fn ($id) => (string) $id)->all();
        $this->addOnOnly = $service->is_add_on_only;
        unset($this->addOnChoices, $this->addOnGroups);
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'categoryId' => ['nullable', 'integer'],
            'duration' => ['required', 'integer', 'min:5', 'max:720'],
            'buffer' => ['required', 'integer', 'min:0', 'max:240'],
            'priceShow' => ['required', 'in:fixed,from,tbc'],
            'price' => [$this->priceShow === 'tbc' ? 'nullable' : 'required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'staffIds' => ['array'],
            'addOnIds' => ['array'],
            'details' => ['nullable', 'string', 'max:3000'],
            'included' => ['nullable', 'string', 'max:1500'],
            'faq' => ['array', 'max:'.self::MAX_FAQ],
            'faq.*.question' => ['nullable', 'string', 'max:200'],
            'faq.*.answer' => ['nullable', 'string', 'max:1000'],
        ], ['price.regex' => 'Enter a price like 15 or 15.50.']);

        $categoryId = $this->categoryId && $this->categories->contains('id', $this->categoryId) ? $this->categoryId : null;

        // Only photos this form uploaded, or the service already had.
        $existing = $this->editingId ? ($this->findService($this->editingId)->photos ?? []) : [];
        $photos = collect($this->photos)->filter(fn ($p) => is_string($p) && (in_array($p, $existing, true) || in_array($p, $this->freshPhotos, true)))
            ->unique()->take(Service::MAX_PHOTOS)->values()->all();

        $data = [
            'name' => $this->name,
            'description' => $this->description ?: null,
            'service_category_id' => $categoryId,
            'duration_minutes' => $this->duration,
            'buffer_minutes' => $this->buffer,
            'price' => $this->priceShow === 'tbc' ? 0 : Money::toMinor($this->price),
            'price_from' => $this->priceShow === 'from',
            'price_tbc' => $this->priceShow === 'tbc',
            'is_active' => $this->active,
            'is_add_on_only' => $this->addOnOnly,
            'photos' => $photos ?: null,
            'details' => trim($this->details) ?: null,
            'included' => collect(preg_split('/\R/', $this->included))->map(fn ($l) => trim(ltrim(trim($l), '-•*')))->filter()->take(12)->values()->all() ?: null,
            'faq' => collect($this->faq)->map(fn ($f) => ['question' => trim($f['question'] ?? ''), 'answer' => trim($f['answer'] ?? '')])
                ->filter(fn ($f) => $f['question'] !== '' && $f['answer'] !== '')->values()->all() ?: null,
        ];

        $service = $this->editingId
            ? tap($this->findService($this->editingId))->update($data)
            : $this->shop->services()->create($data + ['sort_order' => $this->shop->services()->count()]);

        // Only allow staff from this shop.
        $service->staff()->sync($this->staff->pluck('id')->intersect(array_map('intval', $this->staffIds))->all());

        // Suggested extras: other services from this shop, in the order they were ticked.
        $allowed = $this->shop->services()->whereKeyNot($service->id)->pluck('id')->all();
        $addOns = collect($this->addOnIds)->map(fn ($id) => (int) $id)->unique()
            ->filter(fn ($id) => in_array($id, $allowed, true))->values();
        $service->addOns()->sync($addOns->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());

        // Photos taken off the service, and fresh ones not kept, are deleted.
        $gone = array_diff(array_merge($existing, $this->freshPhotos), $photos);
        if ($gone) {
            Storage::disk('public')->delete(array_values($gone));
        }
        $this->freshPhotos = [];
        $this->photos = $photos;

        $this->showForm = false;
        unset($this->categories, $this->uncategorised);
        Flux::toast(variant: 'success', text: 'Service saved.');
    }

    public function updatedPhotoUploads(): void
    {
        $this->validate(
            ['photoUploads.*' => ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:8192']],
            ['photoUploads.*.image' => 'Photos must be images (JPG, PNG, WebP or GIF).', 'photoUploads.*.mimes' => 'Photos must be images (JPG, PNG, WebP or GIF).', 'photoUploads.*.max' => 'Each photo must be 8 MB or smaller.'],
        );

        $room = Service::MAX_PHOTOS - count($this->photos);
        foreach (array_slice($this->photoUploads, 0, max(0, $room)) as $file) {
            $path = ImageUpload::store($file, Service::photoFolder($this->shop->id), 1600);
            $this->photos[] = $path;
            $this->freshPhotos[] = $path;
        }
        if (count($this->photoUploads) > $room) {
            $this->addError('photoUploads', 'A service can have up to '.Service::MAX_PHOTOS.' photos.');
        }
        $this->photoUploads = [];
    }

    public function removeServicePhoto(int $index): void
    {
        $path = $this->photos[$index] ?? null;
        array_splice($this->photos, $index, 1);
        // Never saved, so nothing else uses it.
        if ($path && in_array($path, $this->freshPhotos, true)) {
            Storage::disk('public')->delete($path);
            $this->freshPhotos = array_values(array_diff($this->freshPhotos, [$path]));
        }
    }

    /** Move a photo one place earlier (the first is shown first on the website). */
    public function photoFirst(int $index): void
    {
        if (isset($this->photos[$index]) && $index > 0) {
            $path = array_splice($this->photos, $index, 1)[0];
            array_unshift($this->photos, $path);
        }
    }

    private function discardFreshPhotos(): void
    {
        if ($this->freshPhotos) {
            Storage::disk('public')->delete($this->freshPhotos);
        }
        $this->freshPhotos = [];
    }

    public function delete(int $id): void
    {
        $service = $this->findService($id);

        if ($service->shop->bookings()->where('service_id', $id)->exists()) {
            $service->update(['is_active' => false]);
            Flux::toast(text: 'This service has bookings, so it was hidden instead of deleted.');
        } else {
            $service->delete();
            Flux::toast(text: 'Service deleted.');
        }

        $this->showForm = false;
        unset($this->categories, $this->uncategorised);
    }

    public function editCategory(?int $id = null): void
    {
        $this->editingCategoryId = $id;
        $this->categoryName = $id ? $this->categories->firstWhere('id', $id)?->name ?? '' : '';
        $this->showCategory = true;
    }

    public function saveCategory(): void
    {
        $this->validate(['categoryName' => ['required', 'string', 'max:80']]);

        if ($this->editingCategoryId) {
            $this->shop->serviceCategories()->whereKey($this->editingCategoryId)->update(['name' => $this->categoryName]);
        } else {
            $this->shop->serviceCategories()->create(['name' => $this->categoryName, 'sort_order' => $this->categories->count()]);
        }

        $this->showCategory = false;
        unset($this->categories);
    }

    /** Move a category up (-1) or down (1): the order clients see on the website and when booking. */
    /** A category was dragged to a new position (0 = first). */
    public function sortCategory(int $id, int $position): void
    {
        $order = $this->reorder($this->categories->pluck('id'), $id, $position);
        foreach ($order as $i => $categoryId) {
            ServiceCategory::where('shop_id', $this->shop->id)->whereKey($categoryId)->update(['sort_order' => $i]);
        }
        unset($this->categories);
    }

    /** A service was dragged to a new position within its category (0 = first). */
    public function sortService(int $id, int $position): void
    {
        $service = $this->findService($id);
        $ids = $this->shop->services()->where('service_category_id', $service->service_category_id)->pluck('id');
        foreach ($this->reorder($ids, $id, $position) as $i => $serviceId) {
            Service::where('shop_id', $this->shop->id)->whereKey($serviceId)->update(['sort_order' => $i]);
        }
        unset($this->categories, $this->uncategorised);
    }

    /** The ids with $id taken out and put back at $position. */
    private function reorder($ids, int $id, int $position): array
    {
        $ids = $ids->map(fn ($v) => (int) $v)->values()->all();
        if (! in_array($id, $ids, true)) {
            return $ids;
        }
        $ids = array_values(array_diff($ids, [$id]));
        array_splice($ids, max(0, min($position, count($ids))), 0, [$id]);

        return $ids;
    }

    public function deleteCategory(int $id): void
    {
        ServiceCategory::where('shop_id', $this->shop->id)->whereKey($id)->delete();
        $this->showCategory = false;
        unset($this->categories, $this->uncategorised);
    }

    private function findService(int $id): Service
    {
        return Service::where('shop_id', $this->shop->id)->findOrFail($id);
    }
}; ?>

@php
    $tab = array_key_exists($tab, $this::TABS) ? $tab : 'services';
@endphp
<div class="space-y-6">
    <div>
        <flux:heading size="xl">Services</flux:heading>
        <flux:subheading>What clients can book and buy, and what it costs.</flux:subheading>
    </div>

    <div class="-mx-1 flex gap-1 overflow-x-auto border-b border-zinc-200 px-1 dark:border-zinc-700" role="tablist" aria-label="Services">
        @foreach ($this::TABS as $key => [$label, $icon])
            <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                @class(['-mb-px flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium transition',
                    'border-violet-600 text-zinc-900 dark:text-white' => $tab === $key,
                    'border-transparent text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' => $tab !== $key])>
                <flux:icon :icon="$icon" variant="mini" class="opacity-70" />
                {{ $label }}
                @if ($this->counts[$key])
                    <span class="rounded-full bg-zinc-100 px-1.5 text-xs tabular-nums text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $this->counts[$key] }}</span>
                @endif
            </button>
        @endforeach
    </div>

    @if ($tab === 'packages')
        <livewire:dashboard.packages />
    @elseif ($tab === 'products')
        <livewire:dashboard.products />
    @elseif ($tab === 'memberships')
        <livewire:dashboard.membership-plans />
    @else
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:text>
            @if ($this->counts['services'])
                {{ $this->counts['services'] }} {{ Str::plural('service', $this->counts['services']) }}{{ $this->categories->count() ? ' in '.$this->categories->count().' '.Str::plural('category', $this->categories->count()) : '' }}. Drag <span aria-hidden="true">⠿</span> to reorder; clients see them in this order.
            @else
                What clients can book, how long it takes and what it costs.
            @endif
        </flux:text>
        <div class="flex gap-2">
            <flux:button icon="folder-plus" wire:click="editCategory">Add category</flux:button>
            <flux:button variant="primary" icon="plus" wire:click="create">Add service</flux:button>
        </div>
    </div>

    @php
        $groups = $this->categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'services' => $c->services]);
        if ($this->uncategorised->isNotEmpty()) {
            $groups->push(['id' => null, 'name' => 'Uncategorised', 'services' => $this->uncategorised]);
        }
    @endphp

    @php($categoryCount = $this->categories->count())
    {{-- Drag the dotted handles to reorder: categories by the one beside their name, services by the one on each row. --}}
    <div class="space-y-8" wire:sort="sortCategory" wire:sort:config="{ handle: '[data-category-handle]' }">
    @forelse ($groups as $g => $group)
        <section wire:key="cat-{{ $group['id'] ?? 'none' }}" @if ($group['id']) wire:sort:item="{{ $group['id'] }}" @endif>
            <div class="mb-2 flex items-center gap-2">
                @if ($group['id'] && $categoryCount > 1)
                    <span data-category-handle class="-ml-1 cursor-grab touch-none rounded p-1 text-zinc-400 hover:bg-zinc-100 hover:text-zinc-600 active:cursor-grabbing dark:hover:bg-zinc-800" title="Drag to reorder" aria-label="Drag to reorder {{ $group['name'] }}"><svg class="size-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><circle cx="5.5" cy="3.5" r="1.25"/><circle cx="10.5" cy="3.5" r="1.25"/><circle cx="5.5" cy="8" r="1.25"/><circle cx="10.5" cy="8" r="1.25"/><circle cx="5.5" cy="12.5" r="1.25"/><circle cx="10.5" cy="12.5" r="1.25"/></svg></span>
                @endif
                <h2 class="font-semibold">{{ $group['name'] }}</h2>
                <span class="text-sm text-zinc-400">{{ $group['services']->count() }}</span>
                @if ($group['id'])
                    <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editCategory({{ $group['id'] }})" aria-label="Rename category" />
                    <flux:button size="xs" variant="ghost" icon="plus" wire:click="create({{ $group['id'] }})">Add</flux:button>
                @endif
            </div>
            @php($serviceCount = $group['services']->count())
            <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-900" wire:sort="sortService" wire:sort:config="{ handle: '[data-service-handle]' }">
                @forelse ($group['services'] as $i => $service)
                    <div wire:key="svc-{{ $service->id }}" wire:sort:item="{{ $service->id }}" class="flex items-stretch bg-white dark:bg-zinc-900">
                    @if ($serviceCount > 1)
                        <span data-service-handle class="flex cursor-grab touch-none items-center px-2 text-zinc-400 hover:text-zinc-600 active:cursor-grabbing" title="Drag to reorder" aria-label="Drag to reorder {{ $service->name }}"><svg class="size-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><circle cx="5.5" cy="3.5" r="1.25"/><circle cx="10.5" cy="3.5" r="1.25"/><circle cx="5.5" cy="8" r="1.25"/><circle cx="10.5" cy="8" r="1.25"/><circle cx="5.5" cy="12.5" r="1.25"/><circle cx="10.5" cy="12.5" r="1.25"/></svg></span>
                    @endif
                    <button type="button" wire:click="edit({{ $service->id }})" @class(['flex min-w-0 flex-1 items-center gap-4 p-3 text-left hover:bg-zinc-50 dark:hover:bg-zinc-800/50', 'pl-4' => $serviceCount <= 1])>
                        @if ($thumb = $service->photoUrls()[0] ?? null)
                            <img src="{{ $thumb }}" alt="" class="size-11 shrink-0 rounded-lg object-cover {{ $service->is_active ? '' : 'opacity-50' }}" />
                        @else
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-sm font-semibold text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">{{ Str::upper(Str::substr($service->name, 0, 1)) }}</span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <div class="font-medium {{ $service->is_active ? '' : 'text-zinc-400 line-through' }}">{{ $service->name }}</div>
                            @if ($service->description)
                                <div class="truncate text-sm text-zinc-500">{{ $service->description }}</div>
                            @endif
                            <div class="text-xs text-zinc-500">
                                {{ $service->formattedDuration() }}{{ $service->buffer_minutes ? ' + '.$service->buffer_minutes.'min buffer' : '' }}
                                · {{ $service->staff_count }} {{ Str::plural('team member', $service->staff_count) }}
                                @if ($service->add_ons_count) · suggests {{ $service->add_ons_count }} {{ Str::plural('extra', $service->add_ons_count) }} @endif
                            </div>
                        </div>
                        @if ($service->staff_count === 0)
                            <flux:badge size="sm" color="amber">Not bookable – no team</flux:badge>
                        @elseif (! $service->is_active)
                            <flux:badge size="sm">Hidden</flux:badge>
                        @elseif ($service->is_add_on_only)
                            <flux:badge size="sm" color="sky">Add-on only</flux:badge>
                        @endif
                        <div class="font-semibold tabular-nums">{{ $service->formattedPrice() }}</div>
                    </button>
                    @if ($service->is_active && ! $service->is_add_on_only)
                        <a href="{{ $this->shop->servicePageUrl($service) }}" target="_blank" class="flex items-center px-3 text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200" title="See its page on your website" aria-label="See the {{ $service->name }} page on your website">
                            <flux:icon.arrow-top-right-on-square variant="mini" />
                        </a>
                    @endif
                    </div>
                @empty
                    <div class="p-4 text-sm text-zinc-500">No services in this category.</div>
                @endforelse
            </div>
        </section>
    @empty
        <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700">
            <flux:icon.scissors class="mx-auto size-8 text-zinc-400" />
            <p class="mt-3 text-zinc-500">No services yet. Add what you offer, or <flux:link :href="route('dashboard.import')" wire:navigate>import them</flux:link>.</p>
            <flux:button class="mt-4" variant="primary" wire:click="create">Add your first service</flux:button>
        </div>
    @endforelse
    </div>
    @endif

    {{-- Service form --}}
    <flux:modal wire:model.self="showForm" class="w-full max-w-xl">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Edit service' : 'New service' }}</flux:heading>
                <flux:text class="mt-1">What clients see on your menu and book.</flux:text>
            </div>

            {{-- The basics --}}
            <div class="space-y-4">
                <flux:input wire:model="name" label="Name" placeholder="e.g. Skin fade" required />
                <flux:select wire:model="categoryId" label="Category">
                    <flux:select.option value="">No category</flux:select.option>
                    @foreach ($this->categories as $category)
                        <flux:select.option :value="$category->id">{{ $category->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:textarea wire:model="description" label="Description" badge="Optional" rows="2" placeholder="What's included, who it's for…" />
            </div>

            {{-- Examples of work --}}
            <flux:field>
                <flux:label badge="Optional">Examples of your work</flux:label>
                <flux:description>Photos shown with this service on your website. Up to {{ Service::MAX_PHOTOS }}.</flux:description>
                <div class="mt-1 grid grid-cols-4 gap-2 sm:grid-cols-5">
                    @foreach ($photos as $i => $photo)
                        <div class="group relative aspect-square overflow-hidden rounded-lg bg-zinc-100 dark:bg-zinc-800" wire:key="svc-photo-{{ md5($photo) }}">
                            <img src="{{ Storage::disk('public')->url($photo) }}" alt="" class="size-full object-cover" />
                            @if ($i === 0 && count($photos) > 1)
                                <span class="absolute left-1 top-1 rounded bg-black/60 px-1.5 py-0.5 text-[10px] font-medium text-white">First</span>
                            @endif
                            <div class="absolute inset-x-1 bottom-1 flex justify-end gap-1 opacity-100 transition sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100">
                                @if ($i > 0)
                                    <button type="button" wire:click="photoFirst({{ $i }})" class="rounded bg-black/60 p-1 text-white hover:bg-black/80" aria-label="Show this photo first" title="Show first"><flux:icon.arrow-up-left class="size-3.5" /></button>
                                @endif
                                <button type="button" wire:click="removeServicePhoto({{ $i }})" class="rounded bg-black/60 p-1 text-white hover:bg-black/80" aria-label="Remove photo" title="Remove"><flux:icon.x-mark class="size-3.5" /></button>
                            </div>
                        </div>
                    @endforeach
                    @if (count($photos) < Service::MAX_PHOTOS)
                        <label class="relative flex aspect-square cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed border-zinc-300 text-zinc-500 hover:border-zinc-400 hover:text-zinc-700 dark:border-zinc-600 dark:hover:text-zinc-300">
                            <flux:icon.plus class="size-5" wire:loading.remove wire:target="photoUploads" />
                            <flux:icon.arrow-path class="size-5 animate-spin" wire:loading wire:target="photoUploads" />
                            <span class="text-xs">Add</span>
                            <input type="file" multiple accept="image/png,image/jpeg,image/webp,image/gif" wire:model="photoUploads" class="sr-only" />
                        </label>
                    @endif
                </div>
                <flux:error name="photoUploads" />
                <flux:error name="photoUploads.*" />
            </flux:field>

            {{-- Its own page on the website --}}
            <details class="group rounded-xl border border-zinc-200 dark:border-zinc-700" @if ($details || $included || $faq) open @endif wire:ignore.self>
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-4">
                    <span>
                        <span class="block text-sm font-medium">Service page <flux:badge size="sm" class="ml-1">Optional</flux:badge></span>
                        <span class="mt-0.5 block text-sm text-zinc-500 dark:text-zinc-400">Each service has its own page on your website, which Google can show for searches like "{{ Str::lower($name ?: 'skin fade') }} near me". Add more here to make it stand out.</span>
                    </span>
                    <flux:icon.chevron-down class="size-5 shrink-0 text-zinc-400 transition group-open:rotate-180" />
                </summary>
                <div class="space-y-4 border-t border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:textarea wire:model="details" label="More about it" rows="4" placeholder="What happens, how long it lasts, who it suits, aftercare…" description="Shown on its page in place of the short description. Leave a blank line between paragraphs." />
                    <flux:textarea wire:model="included" label="What's included" rows="4" placeholder="Consultation&#10;Clipper fade down to the skin&#10;Hot towel and styling" description="One a line. Shown as a ticked list." />
                    <flux:field>
                        <flux:label>Questions</flux:label>
                        <flux:description>Things people ask about this service. Google can show these under your page.</flux:description>
                        <div class="mt-2 space-y-3">
                            @foreach ($faq as $i => $item)
                                <div class="space-y-2 rounded-lg bg-zinc-50 p-3 dark:bg-zinc-800/50" wire:key="faq-{{ $i }}">
                                    <div class="flex gap-2">
                                        <flux:input wire:model="faq.{{ $i }}.question" placeholder="e.g. How often should I come back?" aria-label="Question {{ $i + 1 }}" class="flex-1" />
                                        <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeQuestion({{ $i }})" aria-label="Remove question" />
                                    </div>
                                    <flux:textarea wire:model="faq.{{ $i }}.answer" rows="2" placeholder="The answer" aria-label="Answer {{ $i + 1 }}" />
                                </div>
                            @endforeach
                            @if (count($faq) < $this::MAX_FAQ)
                                <flux:button size="sm" icon="plus" wire:click="addQuestion">Add a question</flux:button>
                            @endif
                        </div>
                    </flux:field>
                    @if ($editingId && ($editing = $this->shop->services()->find($editingId)) && $editing->is_active && ! $editing->is_add_on_only)
                        <flux:text class="text-sm"><flux:link :href="$this->shop->servicePageUrl($editing)" target="_blank">See its page</flux:link></flux:text>
                    @endif
                </div>
            </details>

            {{-- Price and time --}}
            <div class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/50">
                <div class="grid gap-4 sm:grid-cols-3">
                    <flux:field>
                        <flux:label>Price</flux:label>
                        <flux:input.group>
                            <flux:input.group.prefix>£</flux:input.group.prefix>
                            @if ($priceShow === 'tbc')
                                <flux:input value="TBC" disabled aria-label="Price to be confirmed" />
                            @else
                                <flux:input wire:model="price" inputmode="decimal" placeholder="0.00" required />
                            @endif
                        </flux:input.group>
                        <flux:error name="price" />
                    </flux:field>
                    <flux:select wire:model="duration" label="Duration">
                        @foreach ([5, 10, 15, 20, 25, 30, 35, 40, 45, 50, 55, 60, 75, 90, 105, 120, 150, 180, 210, 240, 300] as $m)
                            <flux:select.option :value="$m">{{ $m >= 60 ? intdiv($m, 60).'h'.($m % 60 ? ' '.($m % 60).'min' : '') : $m.' min' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="buffer" label="Clean-up after">
                        @foreach ([0, 5, 10, 15, 20, 30, 45, 60] as $m)
                            <flux:select.option :value="$m">{{ $m ? $m.' min' : 'None' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:radio.group wire:model.live="priceShow" label="Show the price as" class="mt-4">
                    <flux:radio value="fixed" label="A set price" description="Like £25." />
                    <flux:radio value="from" label='A "from" price' description="Like from £25, for prices that vary, e.g. by hair length." />
                    <flux:radio value="tbc" label="Price TBC" description="No price shown and no deposit taken. Agree it with the client, e.g. after a consultation." />
                </flux:radio.group>
            </div>

            {{-- Team --}}
            <flux:checkbox.group wire:model="staffIds" variant="pills" label="Who offers this service?">
                @forelse ($this->staff as $member)
                    <flux:checkbox :value="(string) $member->id" :label="$member->name" />
                @empty
                    <flux:text>Add team members first.</flux:text>
                @endforelse
            </flux:checkbox.group>

            {{-- Extras --}}
            <flux:checkbox.group wire:model="addOnIds" variant="pills" label="Suggest as extras" badge="Optional" description="After choosing this service, clients are offered these as optional add-ons.">
                @php($addOnGroups = $this->addOnGroups)
                @forelse ($addOnGroups as $group)
                    @if ($addOnGroups->count() > 1)
                        @php($ticked = count(array_intersect($group['ids'], array_map('strval', $addOnIds))))
                        <div class="flex w-full items-center justify-between gap-2 {{ $loop->first ? '' : 'mt-1' }}" wire:key="addon-group-{{ $group['id'] ?? 'none' }}">
                            <div class="text-xs font-medium uppercase tracking-wide text-zinc-500">
                                {{ $group['name'] }}
                                @if ($ticked)<span class="ml-1 normal-case tracking-normal text-zinc-400">· {{ $ticked }} picked</span>@endif
                            </div>
                            <button type="button" wire:click="toggleAddOnGroup({{ (int) $group['id'] }})" class="text-xs font-medium text-zinc-500 underline-offset-2 hover:text-zinc-800 hover:underline dark:hover:text-white">
                                {{ $ticked === count($group['ids']) ? 'Clear all' : 'Select all' }}
                            </button>
                        </div>
                    @endif
                    @foreach ($group['services'] as $choice)
                        <flux:checkbox :value="(string) $choice->id" wire:key="addon-{{ $choice->id }}" class="whitespace-normal! py-1.5!">
                            <span>{{ $choice->name }} <span class="ml-0.5 opacity-60">{{ $choice->formattedExtraPrice() }}</span></span>
                        </flux:checkbox>
                    @endforeach
                @empty
                    <flux:text>Add another service first.</flux:text>
                @endforelse
            </flux:checkbox.group>

            {{-- Visibility --}}
            <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                <div class="p-4">
                    <flux:switch wire:model="active" label="Bookable online" description="Turn off to hide it from clients without deleting it." />
                </div>
                <div class="p-4">
                    <flux:switch wire:model="addOnOnly" label="Only offer as an add-on" description="Hide it from the menu: clients can only add it to another service (e.g. a beard tidy or nail art)." />
                </div>
            </div>

            <div class="flex items-center justify-between gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                @if ($editingId)
                    <flux:button variant="ghost" size="sm" icon="trash" class="text-red-600! hover:text-red-700! dark:text-red-400!" wire:click="delete({{ $editingId }})" wire:confirm="Delete this service?">Delete</flux:button>
                @else
                    <span></span>
                @endif
                <div class="flex gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ $editingId ? 'Save changes' : 'Add service' }}</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>

    {{-- Category form --}}
    <flux:modal wire:model.self="showCategory" class="w-full max-w-sm">
        <form wire:submit="saveCategory" class="space-y-4">
            <flux:heading size="lg">{{ $editingCategoryId ? 'Rename category' : 'New category' }}</flux:heading>
            <flux:input wire:model="categoryName" label="Name" placeholder="e.g. Beard" required />
            <div class="flex items-center justify-between">
                @if ($editingCategoryId)
                    <flux:button size="sm" variant="danger" wire:click="deleteCategory({{ $editingCategoryId }})" wire:confirm="Delete this category? Its services will become uncategorised.">Delete</flux:button>
                @else
                    <span></span>
                @endif
                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
