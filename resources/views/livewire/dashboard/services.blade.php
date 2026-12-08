<?php

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Support\CurrentShop;
use App\Support\Money;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Services')] class extends Component {
    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public string $description = '';
    public ?int $categoryId = null;
    public int $duration = 30;
    public int $buffer = 0;
    public string $price = '';
    public bool $priceFrom = false;
    public bool $active = true;
    public array $staffIds = [];
    /** Services suggested as extras when this one is booked. */
    public array $addOnIds = [];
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
        $this->reset('editingId', 'name', 'description', 'buffer', 'price', 'priceFrom', 'addOnIds', 'addOnOnly');
        unset($this->addOnChoices, $this->addOnGroups);
        $this->duration = 30;
        $this->active = true;
        $this->categoryId = $categoryId;
        $this->staffIds = $this->staff->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $service = $this->findService($id);
        $this->resetErrorBag();
        $this->editingId = $service->id;
        $this->name = $service->name;
        $this->description = (string) $service->description;
        $this->categoryId = $service->service_category_id;
        $this->duration = $service->duration_minutes;
        $this->buffer = $service->buffer_minutes;
        $this->price = Money::toMajor($service->price);
        $this->priceFrom = $service->price_from;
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
            'price' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'staffIds' => ['array'],
            'addOnIds' => ['array'],
        ], ['price.regex' => 'Enter a price like 15 or 15.50.']);

        $categoryId = $this->categoryId && $this->categories->contains('id', $this->categoryId) ? $this->categoryId : null;

        $data = [
            'name' => $this->name,
            'description' => $this->description ?: null,
            'service_category_id' => $categoryId,
            'duration_minutes' => $this->duration,
            'buffer_minutes' => $this->buffer,
            'price' => Money::toMinor($this->price),
            'price_from' => $this->priceFrom,
            'is_active' => $this->active,
            'is_add_on_only' => $this->addOnOnly,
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

        $this->showForm = false;
        unset($this->categories, $this->uncategorised);
        Flux::toast(variant: 'success', text: 'Service saved.');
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

<div class="space-y-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="xl">Services</flux:heading>
            <flux:subheading>What clients can book, how long it takes and what it costs.</flux:subheading>
        </div>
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
                    <button type="button" wire:click="edit({{ $service->id }})" class="flex min-w-0 flex-1 items-center gap-4 p-4 text-left hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                        <div class="min-w-0 flex-1">
                            <div class="font-medium {{ $service->is_active ? '' : 'text-zinc-400 line-through' }}">{{ $service->name }}</div>
                            <div class="text-sm text-zinc-500">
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
                    </div>
                @empty
                    <div class="p-4 text-sm text-zinc-500">No services in this category.</div>
                @endforelse
            </div>
        </section>
    @empty
        <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700">
            <p class="text-zinc-500">No services yet.</p>
            <flux:button class="mt-4" variant="primary" wire:click="create">Add your first service</flux:button>
        </div>
    @endforelse
    </div>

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

            {{-- Price and time --}}
            <div class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/50">
                <div class="grid gap-4 sm:grid-cols-3">
                    <flux:field>
                        <flux:label>Price</flux:label>
                        <flux:input.group>
                            <flux:input.group.prefix>£</flux:input.group.prefix>
                            <flux:input wire:model="price" inputmode="decimal" placeholder="0.00" required />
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
                <flux:checkbox wire:model="priceFrom" label='Show as a "from" price' description="For prices that vary, e.g. by hair length." class="mt-4" />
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
                            <span>{{ $choice->name }} <span class="ml-0.5 opacity-60">+{{ $choice->formattedPrice() }}</span></span>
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
