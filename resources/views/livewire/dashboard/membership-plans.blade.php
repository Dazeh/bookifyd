<?php

use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Support\CurrentShop;
use App\Support\Money;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

/** Monthly memberships the shop sells ("Unlimited trims, £35 a month"), shown on the Services page. */
new class extends Component {
    public ?int $editingId = null;
    public string $name = '';
    public string $description = '';
    public string $price = '';
    public array $serviceIds = [];
    /** Visits a month for those services; blank = unlimited. */
    public ?int $visits = null;
    public int $discount = 0;

    #[Computed]
    public function shop()
    {
        return CurrentShop::getOrFail();
    }

    #[Computed]
    public function plans()
    {
        return $this->shop->membershipPlans()->withCount(['memberships as members' => fn ($q) => $q->where('status', Membership::ACTIVE)])->orderBy('price')->get();
    }

    #[Computed]
    public function services()
    {
        return $this->shop->services()->active()->bookableAlone()->orderBy('name')->get();
    }

    public function edit(?int $id = null): void
    {
        $this->resetErrorBag();
        $plan = $id ? $this->find($id) : null;
        $this->editingId = $plan?->id;
        $this->name = (string) $plan?->name;
        $this->description = (string) $plan?->description;
        $this->price = $plan ? Money::toMajor($plan->price) : '';
        $this->serviceIds = array_map('strval', $plan?->service_ids ?? []);
        $this->visits = $plan?->visits;
        $this->discount = $plan?->discount_percent ?? 0;
        Flux::modal('membership-plan')->show();
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:300'],
            'price' => ['required', 'numeric', 'min:1', 'max:10000'],
            'serviceIds' => ['array'],
            'serviceIds.*' => ['in:'.$this->services->pluck('id')->implode(',')],
            'visits' => ['nullable', 'integer', 'min:1', 'max:60'],
            'discount' => ['integer', 'min:0', 'max:100'],
        ], [], ['serviceIds.*' => 'service']);

        if (! $this->serviceIds && $this->discount === 0) {
            $this->addError('serviceIds', 'Choose services it covers, a discount, or both.');

            return;
        }

        $data = [
            'name' => $this->name,
            'description' => $this->description ?: null,
            'price' => Money::toMinor($this->price),
            'service_ids' => array_map('intval', $this->serviceIds) ?: null,
            'visits' => $this->serviceIds ? ($this->visits ?: null) : null,
            'discount_percent' => $this->discount,
        ];

        $this->editingId ? $this->find($this->editingId)->update($data) : $this->shop->membershipPlans()->create($data);

        unset($this->plans);
        Flux::modal('membership-plan')->close();
        Flux::toast(variant: 'success', text: 'Membership saved. Members who already joined keep what they signed up to.');
    }

    public function toggle(int $id): void
    {
        $plan = $this->find($id);
        $plan->update(['is_active' => ! $plan->is_active]);
        unset($this->plans);
    }

    private function find(int $id): MembershipPlan
    {
        return $this->shop->membershipPlans()->findOrFail($id);
    }
}; ?>

<section class="space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="lg">Memberships</flux:heading>
            <flux:text class="text-sm">A monthly plan clients join online, like unlimited trims for £35 a month. Paid by card into your Stripe account each month; it pays for their bookings automatically.</flux:text>
        </div>
        <flux:button size="sm" icon="plus" wire:click="edit">New membership</flux:button>
    </div>

    @unless ($this->shop->canTakePayments())
        <flux:callout icon="credit-card" variant="warning" heading="Connect Stripe to sell memberships">
            <flux:callout.text>Clients pay monthly by card, so your Stripe account needs to be connected first. <flux:link :href="route('dashboard.settings').'#payments'" wire:navigate>Go to Payments</flux:link></flux:callout.text>
        </flux:callout>
    @endunless

    @if ($this->plans->isNotEmpty())
        <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @foreach ($this->plans as $plan)
                <div class="flex flex-wrap items-center gap-3 p-3 text-sm" wire:key="mp-{{ $plan->id }}">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">{{ $plan->name }} · {{ $this->shop->formatMoney($plan->price) }} a month</div>
                        <div class="text-zinc-500">{{ implode(' · ', $plan->benefits()) }} · {{ $plan->members }} {{ Str::plural('member', $plan->members) }}</div>
                    </div>
                    @unless ($plan->is_active)
                        <flux:badge size="sm">Not on sale</flux:badge>
                    @endunless
                    <flux:button size="xs" variant="ghost" wire:click="toggle({{ $plan->id }})">{{ $plan->is_active ? 'Stop selling' : 'Sell again' }}</flux:button>
                    <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="edit({{ $plan->id }})" aria-label="Edit" />
                </div>
            @endforeach
        </div>
        @if ($this->shop->sellsMemberships())
            <flux:text class="text-sm">Clients join at <flux:link :href="$this->shop->membershipsUrl()" target="_blank">{{ preg_replace('#^https?://#', '', $this->shop->membershipsUrl()) }}</flux:link>. Add a Memberships section to your website to show them off.</flux:text>
        @endif
    @endif

    <flux:modal name="membership-plan" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit membership' : 'New membership' }}</flux:heading>
            <div class="grid grid-cols-[1fr_8rem] gap-3">
                <flux:input wire:model="name" label="Name" placeholder="e.g. Unlimited trims" required />
                <flux:input wire:model="price" type="number" step="0.01" min="1" label="Price a month" required />
            </div>
            <flux:checkbox.group wire:model.live="serviceIds" label="Services it pays for">
                @foreach ($this->services as $service)
                    <flux:checkbox :value="(string) $service->id" :label="$service->name.' ('.$service->formattedPrice().')'" />
                @endforeach
            </flux:checkbox.group>
            <flux:error name="serviceIds" />
            @if ($serviceIds)
                <flux:input wire:model="visits" type="number" min="1" max="60" label="Visits a month" placeholder="Unlimited" class="max-w-40" description="Leave empty for unlimited." />
            @endif
            <flux:input wire:model="discount" type="number" min="0" max="100" label="Discount on everything else (%)" class="max-w-40" description="0 for none. Also applies to extras added to covered services." />
            <flux:textarea wire:model="description" label="Small print (optional)" rows="2" maxlength="300" placeholder="e.g. One visit a week. Book online while signed in." />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
