<?php

use App\Models\Product;
use App\Support\CurrentShop;
use App\Support\ImageUpload;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/** Products the shop sells over the counter, shown on the Services page. Listed on the website; no checkout. */
new class extends Component {
    use WithFileUploads;

    public ?int $editingId = null;
    public string $name = '';
    public string $brand = '';
    public string $description = '';
    public string $price = '';
    public $photo = null;
    public ?string $photoPath = null;
    public bool $removePhoto = false;

    #[Computed]
    public function shop()
    {
        return CurrentShop::getOrFail();
    }

    #[Computed]
    public function products()
    {
        return $this->shop->products()->orderBy('sort_order')->orderBy('name')->get();
    }

    /** Whether the website shows them, to suggest adding the section. */
    #[Computed]
    public function onWebsite(): bool
    {
        return collect($this->shop->site()->sections)->contains('type', 'products');
    }

    public function edit(?int $id = null): void
    {
        $this->resetErrorBag();
        $product = $id ? $this->find($id) : null;
        $this->editingId = $product?->id;
        $this->name = (string) $product?->name;
        $this->brand = (string) $product?->brand;
        $this->description = (string) $product?->description;
        $this->price = $product ? Money::toMajor($product->price) : '';
        $this->photo = null;
        $this->photoPath = $product?->photo_path;
        $this->removePhoto = false;
        Flux::modal('product')->show();
    }

    public function clearPhoto(): void
    {
        $this->photo = null;
        $this->removePhoto = true;
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'brand' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:300'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'photo' => ['nullable', 'image', 'max:10240'],
        ]);

        $product = $this->editingId ? $this->find($this->editingId) : null;
        $old = $product?->photo_path;
        $path = $this->photo
            ? ImageUpload::store($this->photo, 'products/'.$this->shop->id, 1000)
            : ($this->removePhoto ? null : $old);

        $data = [
            'name' => trim($this->name),
            'brand' => trim($this->brand) ?: null,
            'description' => trim($this->description) ?: null,
            'price' => Money::toMinor($this->price),
            'photo_path' => $path,
        ];

        $product
            ? $product->update($data)
            : $this->shop->products()->create($data + ['sort_order' => $this->shop->products()->count()]);

        if ($old && $old !== $path) {
            Storage::disk('public')->delete($old);
        }

        unset($this->products);
        Flux::modal('product')->close();
        Flux::toast(variant: 'success', text: 'Product saved.');
        $this->dispatch('services-changed');
    }

    public function toggle(int $id): void
    {
        $product = $this->find($id);
        $product->update(['is_active' => ! $product->is_active]);
        unset($this->products);
    }

    /** Move a product up or down the list (the order it shows on the website). */
    public function move(int $id, int $by): void
    {
        $ids = $this->products->pluck('id')->all();
        $from = array_search($id, $ids, true);
        $to = $from === false ? false : $from + $by;
        if ($to === false || $to < 0 || $to >= count($ids)) {
            return;
        }
        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
        foreach ($ids as $i => $productId) {
            Product::whereKey($productId)->where('shop_id', $this->shop->id)->update(['sort_order' => $i]);
        }
        unset($this->products);
    }

    public function delete(int $id): void
    {
        $this->find($id)->delete();
        unset($this->products);
        Flux::modal('product')->close();
        Flux::toast(text: 'Product deleted.');
        $this->dispatch('services-changed');
    }

    private function find(int $id): Product
    {
        return $this->shop->products()->findOrFail($id);
    }
}; ?>

<section class="space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:text>What you sell in the shop, like styling products or aftercare. They're listed on your website with their prices; clients buy them when they visit.</flux:text>
        </div>
        @if ($this->products->isNotEmpty())
            <flux:button size="sm" icon="plus" wire:click="edit">New product</flux:button>
        @endif
    </div>

    @if ($this->products->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700">
            <flux:icon.shopping-bag class="mx-auto size-8 text-zinc-400" />
            <p class="mt-3 text-zinc-500">No products yet. Add the styling products and aftercare you sell, so clients know before they visit.</p>
            <flux:button class="mt-4" variant="primary" icon="plus" wire:click="edit">New product</flux:button>
        </div>
    @else
        @unless ($this->onWebsite)
            <flux:callout icon="light-bulb" color="sky">
                <flux:callout.text>To show these on your website, add a <strong>Products</strong> section in the <flux:link :href="route('dashboard.website')" wire:navigate>website builder</flux:link>.</flux:callout.text>
            </flux:callout>
        @endunless
        <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @foreach ($this->products as $product)
                <div class="flex flex-wrap items-center gap-3 p-3 text-sm" wire:key="product-{{ $product->id }}">
                    @if ($url = $product->photoUrl())
                        <img src="{{ $url }}" alt="" class="size-10 shrink-0 rounded-lg object-cover" />
                    @else
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-zinc-100 dark:bg-zinc-800"><flux:icon.shopping-bag variant="mini" class="text-zinc-400" /></span>
                    @endif
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">{{ $product->name }}</div>
                        <div class="text-zinc-500">{{ collect([$product->brand, $this->shop->formatMoney($product->price)])->filter()->implode(' · ') }}</div>
                    </div>
                    @unless ($product->is_active)
                        <flux:badge size="sm">Hidden</flux:badge>
                    @endunless
                    <div class="flex items-center">
                        <flux:button size="xs" variant="ghost" icon="chevron-up" wire:click="move({{ $product->id }}, -1)" aria-label="Move up" :disabled="$loop->first" />
                        <flux:button size="xs" variant="ghost" icon="chevron-down" wire:click="move({{ $product->id }}, 1)" aria-label="Move down" :disabled="$loop->last" />
                        <flux:button size="xs" variant="ghost" wire:click="toggle({{ $product->id }})">{{ $product->is_active ? 'Hide' : 'Show' }}</flux:button>
                        <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="edit({{ $product->id }})" aria-label="Edit" />
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <flux:modal name="product" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit product' : 'New product' }}</flux:heading>
            <flux:input wire:model="name" label="Name" placeholder="e.g. Matte clay" required />
            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="brand" label="Brand" badge="Optional" placeholder="e.g. Reuzel" />
                <flux:input wire:model="price" type="number" step="0.01" min="0" label="Price" required />
            </div>
            <flux:textarea wire:model="description" label="Description" badge="Optional" rows="2" placeholder="Strong hold, no shine. Good for short, textured styles." />
            <flux:field>
                <flux:label badge="Optional">Photo</flux:label>
                <div class="mt-1 flex items-center gap-3">
                    @if ($photo)
                        <img src="{{ $photo->temporaryUrl() }}" alt="" class="size-16 rounded-lg object-cover" />
                    @elseif ($photoPath && ! $removePhoto)
                        <img src="{{ Storage::disk('public')->url($photoPath) }}" alt="" class="size-16 rounded-lg object-cover" />
                    @endif
                    <label class="cursor-pointer">
                        <span class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-600 dark:hover:bg-zinc-800">
                            <flux:icon.photo variant="mini" wire:loading.remove wire:target="photo" />
                            <flux:icon.arrow-path variant="mini" class="animate-spin" wire:loading wire:target="photo" />
                            {{ $photo || ($photoPath && ! $removePhoto) ? 'Change' : 'Add a photo' }}
                        </span>
                        <input type="file" accept="image/png,image/jpeg,image/webp" wire:model="photo" class="sr-only" />
                    </label>
                    @if ($photo || ($photoPath && ! $removePhoto))
                        <flux:button size="sm" variant="ghost" wire:click="clearPhoto">Remove</flux:button>
                    @endif
                </div>
                <flux:error name="photo" />
            </flux:field>
            <div class="flex items-center justify-between gap-2">
                @if ($editingId)
                    <flux:button variant="ghost" size="sm" icon="trash" class="text-red-600! hover:text-red-700! dark:text-red-400!" wire:click="delete({{ $editingId }})" wire:confirm="Delete this product?">Delete</flux:button>
                @else
                    <span></span>
                @endif
                <div class="flex gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Save</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>
</section>
