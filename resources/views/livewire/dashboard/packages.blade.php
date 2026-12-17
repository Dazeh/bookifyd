<?php

use App\Models\Package;
use App\Support\CurrentShop;
use App\Support\Money;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

/** Packages the shop sells ("5 haircuts for £80"), shown on the Services page. Sold to clients from their page. */
new class extends Component {
    public ?int $editingId = null;
    public string $name = '';
    public ?int $serviceId = null;
    public int $sessions = 5;
    public string $price = '';
    public ?int $validMonths = null;

    #[Computed]
    public function shop()
    {
        return CurrentShop::getOrFail();
    }

    #[Computed]
    public function packages()
    {
        return $this->shop->packages()->with('service')->orderBy('name')->get();
    }

    #[Computed]
    public function services()
    {
        return $this->shop->services()->active()->bookableAlone()->orderBy('name')->get();
    }

    public function edit(?int $id = null): void
    {
        $this->resetErrorBag();
        $package = $id ? $this->find($id) : null;
        $this->editingId = $package?->id;
        $this->name = (string) $package?->name;
        $this->serviceId = $package?->service_id ?? $this->services->first()?->id;
        $this->sessions = $package?->sessions ?? 5;
        $this->price = $package ? Money::toMajor($package->price) : '';
        $this->validMonths = $package?->valid_months;
        Flux::modal('package')->show();
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'serviceId' => ['required', 'integer', 'in:'.$this->services->pluck('id')->implode(',')],
            'sessions' => ['required', 'integer', 'min:2', 'max:100'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'validMonths' => ['nullable', 'integer', 'min:1', 'max:36'],
        ], [], ['serviceId' => 'service', 'validMonths' => 'valid for']);

        $data = ['name' => $this->name, 'service_id' => $this->serviceId, 'sessions' => $this->sessions, 'price' => Money::toMinor($this->price), 'valid_months' => $this->validMonths ?: null];

        $this->editingId
            ? $this->find($this->editingId)->update($data)
            : $this->shop->packages()->create($data);

        unset($this->packages);
        Flux::modal('package')->close();
        Flux::toast(variant: 'success', text: 'Package saved.');
        $this->dispatch('services-changed');
    }

    public function toggle(int $id): void
    {
        $package = $this->find($id);
        $package->update(['is_active' => ! $package->is_active]);
        unset($this->packages);
    }

    private function find(int $id): Package
    {
        return $this->shop->packages()->findOrFail($id);
    }
}; ?>

<section class="space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:text>Sell a bundle up front, like 5 haircuts for the price of 4. Add one to a client from their page; each booking for that service then uses a visit, online or in the calendar.</flux:text>
        </div>
        @if ($this->packages->isNotEmpty())
            <flux:button size="sm" icon="plus" wire:click="edit">New package</flux:button>
        @endif
    </div>

    @if ($this->packages->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700">
            <flux:icon.ticket class="mx-auto size-8 text-zinc-400" />
            <p class="mt-3 text-zinc-500">No packages yet. Regulars love paying up front for a saving.</p>
            <flux:button class="mt-4" variant="primary" icon="plus" wire:click="edit">New package</flux:button>
        </div>
    @else
        <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @foreach ($this->packages as $package)
                <div class="flex flex-wrap items-center gap-3 p-3 text-sm" wire:key="pkg-{{ $package->id }}">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">{{ $package->name }}</div>
                        <div class="text-zinc-500">{{ $package->summary() }}{{ $package->savingAmount() ? ' · saves '.$this->shop->formatMoney($package->savingAmount()) : '' }}{{ $package->valid_months ? ' · valid '.$package->valid_months.' months' : '' }}</div>
                    </div>
                    @unless ($package->is_active)
                        <flux:badge size="sm">Not on sale</flux:badge>
                    @endunless
                    <flux:button size="xs" variant="ghost" wire:click="toggle({{ $package->id }})">{{ $package->is_active ? 'Stop selling' : 'Sell again' }}</flux:button>
                    <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="edit({{ $package->id }})" aria-label="Edit" />
                </div>
            @endforeach
        </div>
    @endif

    <flux:modal name="package" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit package' : 'New package' }}</flux:heading>
            <flux:input wire:model="name" label="Name" placeholder="e.g. 5 haircuts" required />
            <flux:select wire:model="serviceId" label="Service">
                @foreach ($this->services as $service)
                    <flux:select.option :value="$service->id">{{ $service->name }} ({{ $service->formattedPrice() }})</flux:select.option>
                @endforeach
            </flux:select>
            <div class="grid grid-cols-3 gap-3">
                <flux:input wire:model="sessions" type="number" min="2" max="100" label="Visits" />
                <flux:input wire:model="price" type="number" step="0.01" min="0" label="Price" />
                <flux:input wire:model="validMonths" type="number" min="1" max="36" label="Months valid" placeholder="Forever" />
            </div>
            <flux:text class="text-xs">Changing a package doesn't change ones already sold.</flux:text>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
