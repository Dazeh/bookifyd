<?php

use App\Enums\BookingStatus;
use App\Models\Customer;
use App\Support\CurrentShop;
use Flux\Flux;
use Livewire\Volt\Component;

new class extends Component {
    use \Livewire\WithFileUploads;

    public Customer $customer;

    public string $birthday = '';
    public bool $blocked = false;
    public bool $always_deposit = false;

    /** Photos being added to the client's record, and a note for them. */
    public array $newPhotos = [];
    public string $photoNote = '';

    /** Selling a package. */
    public ?int $packageId = null;
    public string $packageMethod = 'card';

    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $notes = '';
    public bool $marketing_opt_in = false;

    /** Staff who can only see their own clients: only someone they've had a booking with. */
    private function allowed(Customer $customer): bool
    {
        $only = CurrentShop::onlyStaffId();

        return $customer->shop_id === CurrentShop::getOrFail()->id
            && ($only === null || $customer->bookings()->where('staff_id', $only)->exists());
    }

    public function mount(Customer $customer): void
    {
        abort_unless($this->allowed($customer), 404);

        $this->customer = $customer;
        $this->name = $customer->name;
        $this->email = (string) $customer->email;
        $this->phone = (string) $customer->phone;
        $this->notes = (string) $customer->notes;
        $this->marketing_opt_in = (bool) $customer->marketing_opt_in;
        $this->birthday = (string) $customer->birthday?->format('Y-m-d');
        $this->blocked = $customer->isBlocked();
        $this->always_deposit = (bool) $customer->always_deposit;
    }

    public function updatedNewPhotos(): void
    {
        abort_unless($this->allowed($this->customer), 404);
        $this->validate(['newPhotos' => ['array', 'max:'.Customer::MAX_PHOTOS], 'newPhotos.*' => Customer::photoRules()], ['newPhotos.*.image' => 'Photos must be images.', 'newPhotos.*.mimes' => 'Photos must be images (JPG, PNG or WebP).', 'newPhotos.*.max' => 'Each photo can be up to 10 MB.']);

        $added = $this->customer->addPhotos($this->newPhotos, $this->photoNote);
        $this->reset('newPhotos', 'photoNote');
        Flux::toast(variant: 'success', text: $added === 1 ? 'Photo added.' : $added.' photos added.');
    }

    public function removePhoto(int $index): void
    {
        abort_unless($this->allowed($this->customer), 404);
        $this->customer->removePhoto($index);
    }

    public function sellPackage(): void
    {
        abort_unless($this->allowed($this->customer), 404);
        $this->validate(['packageId' => ['required', 'integer'], 'packageMethod' => ['required', 'in:card,cash,other']], [], ['packageId' => 'package']);
        $package = $this->customer->shop->packages()->where('is_active', true)->findOrFail($this->packageId);

        $this->customer->packages()->create([
            'shop_id' => $this->customer->shop_id,
            'package_id' => $package->id,
            'service_id' => $package->service_id,
            'name' => $package->name,
            'sessions' => $package->sessions,
            'price_paid' => $package->price,
            'paid_method' => $this->packageMethod,
            'expires_at' => $package->valid_months ? now()->addMonths($package->valid_months) : null,
            'sold_by' => auth()->id(),
        ]);

        $this->reset('packageId');
        Flux::toast(variant: 'success', text: $package->name.' added. Their next '.$package->sessions.' '.$package->service->name.' bookings are covered.');
    }

    /** Cancel a client's membership for them: it runs to the end of the month they've paid for. */
    public function cancelMembership(int $id, \App\Services\Memberships $memberships): void
    {
        abort_unless($this->allowed($this->customer) && auth()->user()->canManageShop($this->customer->shop), 403);
        $membership = $this->customer->memberships()->findOrFail($id);
        $memberships->cancel($membership);
        Flux::toast(text: 'Membership ends on '.$membership->fresh()->current_period_end?->format('j F Y').'.');
    }

    public function removePackage(int $id): void
    {
        abort_unless($this->allowed($this->customer) && auth()->user()->canManageShop($this->customer->shop), 403);
        $this->customer->packages()->findOrFail($id)->delete();
        Flux::toast(text: 'Package removed.');
    }

    public function rendering($view): void
    {
        $view->title($this->customer->name);
    }

    public function save(): void
    {
        abort_unless($this->allowed($this->customer), 404);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255', 'unique:customers,email,'.$this->customer->id.',id,shop_id,'.$this->customer->shop_id],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'marketing_opt_in' => ['boolean'],
            'birthday' => ['nullable', 'date', 'before:today'],
            'always_deposit' => ['boolean'],
        ]);

        $data['email'] = $data['email'] ? strtolower($data['email']) : null;
        $data['birthday'] = $data['birthday'] ?: null;
        $data['blocked_at'] = $this->blocked ? ($this->customer->blocked_at ?? now()) : null;
        $this->customer->update($data);

        Flux::toast(variant: 'success', text: 'Client saved.');
    }

    public function with(): array
    {
        $shop = $this->customer->shop;
        $only = CurrentShop::onlyStaffId();
        $bookings = $this->customer->bookings()->with('service', 'extras', 'staff')
            ->when($only !== null, fn ($q) => $q->where('staff_id', $only))
            ->orderByDesc('starts_at')->get();
        $visits = $bookings->where('status', BookingStatus::Completed);

        return [
            'shop' => $shop,
            'bookings' => $bookings,
            'packages' => $this->customer->packages()->with('service')->get(),
            'memberships' => $this->customer->memberships()->where('status', '!=', \App\Models\Membership::PENDING)->get(),
            'forSale' => $shop->packages()->where('is_active', true)->with('service')->get(),
            'stats' => [
                'Visits' => $visits->count(),
                'Spent' => $shop->formatMoney((int) $visits->sum('price')),
                'No-shows' => $bookings->where('status', BookingStatus::NoShow)->count(),
                'Cancellations' => $bookings->where('status', BookingStatus::Cancelled)->count(),
            ],
        ];
    }
}; ?>

<div class="space-y-6">
    <div>
        <flux:link :href="route('dashboard.customers')" wire:navigate class="text-sm">← Clients</flux:link>
        <flux:heading size="xl" class="mt-2">{{ $customer->name }}</flux:heading>
        @if ($customer->isBlocked())
            <flux:badge color="red" icon="no-symbol" class="mt-2">Blocked from booking online</flux:badge>
        @endif
        <flux:subheading>Client since {{ $customer->created_at->format('F Y') }}{{ $customer->user_id ? ' · has an online account' : '' }}{{ $customer->emails_opt_out_at ? ' · turned off review and "book again" emails' : '' }}</flux:subheading>
    </div>

    @php($missed = $stats['No-shows'])
    @if ($missed > 0)
        <flux:callout icon="exclamation-triangle" variant="warning" :heading="$customer->name.' has missed '.$missed.' '.Str::plural('appointment', $missed).'.'">
            <flux:callout.text>
                @if ($shop->deposit_type === \App\Enums\DepositType::None || ! $shop->canTakePayments())
                    You can ask clients who miss appointments to pay a deposit when they book. <flux:link :href="route('dashboard.settings').'#payments'" wire:navigate>Set it up in Settings</flux:link>.
                @elseif ($shop->asksDepositFrom($customer))
                    {{ $shop->deposit_type === \App\Enums\DepositType::Card ? 'They save a card when they book online, so you can charge a no-show fee.' : 'They pay a deposit when they book online.' }}
                @else
                    They'll be asked for {{ $shop->deposit_type === \App\Enums\DepositType::Card ? 'a card' : 'a deposit' }} once they've missed {{ $shop->deposit_no_show_threshold }}.
                @endif
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid gap-4 sm:grid-cols-4">
        @foreach ($stats as $label => $value)
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">{{ $label }}</div>
                <div class="text-2xl font-semibold tabular-nums">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid gap-8 lg:grid-cols-[360px_1fr]">
        <form wire:submit="save" class="space-y-4">
            <flux:input wire:model="name" label="Name" />
            <flux:input wire:model="phone" label="Phone" type="tel" />
            <flux:input wire:model="email" label="Email" type="email" />
            <flux:textarea wire:model="notes" label="Notes" rows="5" placeholder="Preferences, clipper grades, allergies…" />
            <flux:input wire:model="birthday" label="Birthday" type="date" description="Optional. Any year is fine if you only know the day." />
            <flux:checkbox wire:model="marketing_opt_in" label="Happy to receive offers" />
            <flux:checkbox wire:model="always_deposit" label="Always ask for a deposit or card" description="When they book online, whatever your usual rule." />
            <flux:checkbox wire:model="blocked" label="Block from booking online" description="They're asked to contact you instead. Bookings they already have stay." />
            <flux:button type="submit" variant="primary">Save</flux:button>
        </form>

        <div class="space-y-8">
        {{-- Memberships --}}
        @if ($memberships->isNotEmpty())
            <div>
                <flux:heading size="lg" class="mb-3">Membership</flux:heading>
                @foreach ($memberships as $m)
                    <div class="mb-2 flex flex-wrap items-center gap-3 rounded-xl border border-zinc-200 p-3 text-sm dark:border-zinc-700" wire:key="ms-{{ $m->id }}">
                        <div class="min-w-0 flex-1">
                            <div class="font-medium">{{ $m->name }} · {{ $shop->formatMoney($m->price) }} a month</div>
                            <div class="text-zinc-500">{{ implode(' · ', $m->benefits()) }}@if ($m->isActive() && $m->visits !== null && $m->service_ids) · {{ max(0, $m->visits - $m->visitsUsed(now())) }} of {{ $m->visits }} visits left this month @endif</div>
                        </div>
                        <flux:badge size="sm" :color="['active' => $m->cancel_at_period_end ? 'amber' : 'green', 'past_due' => 'red'][$m->status] ?? 'zinc'">{{ $m->statusLabel() }}</flux:badge>
                        @if ($m->status === \App\Models\Membership::ACTIVE && ! $m->cancel_at_period_end && auth()->user()->canManageShop($shop))
                            <flux:button size="xs" variant="ghost" wire:click="cancelMembership({{ $m->id }})" wire:confirm="Cancel {{ $customer->name }}'s membership? It runs until {{ $m->current_period_end?->format('j F') }}, then no more payments are taken.">Cancel</flux:button>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Packages --}}
        @if ($packages->isNotEmpty() || $forSale->isNotEmpty())
            <div>
                <flux:heading size="lg" class="mb-3">Packages</flux:heading>
                @foreach ($packages as $p)
                    <div class="mb-2 flex items-center gap-3 rounded-xl border border-zinc-200 p-3 text-sm dark:border-zinc-700" wire:key="pk-{{ $p->id }}">
                        <div class="flex-1">
                            <div class="font-medium">{{ $p->name }}</div>
                            <div class="text-zinc-500">{{ $p->remaining() }} of {{ $p->sessions }} {{ $p->service?->name }} left · bought {{ $p->created_at->format('j M Y') }}{{ $p->expires_at ? ' · '.($p->hasExpired() ? 'expired ' : 'until ').$p->expires_at->format('j M Y') : '' }}</div>
                        </div>
                        @if (! $p->isUsable())
                            <flux:badge size="sm">{{ $p->hasExpired() ? 'Expired' : 'Used up' }}</flux:badge>
                        @endif
                        @if (auth()->user()->canManageShop($shop))
                            <flux:button size="xs" variant="ghost" icon="trash" wire:click="removePackage({{ $p->id }})" wire:confirm="Remove {{ $p->name }} from {{ $customer->name }}? Use this for mistakes; it doesn't refund anything." aria-label="Remove" />
                        @endif
                    </div>
                @endforeach
                @if ($forSale->isNotEmpty())
                    <form wire:submit="sellPackage" class="mt-3 flex flex-wrap items-end gap-2">
                        <flux:select wire:model="packageId" label="Sell a package" placeholder="Choose…" class="min-w-56">
                            @foreach ($forSale as $pkg)
                                <flux:select.option :value="$pkg->id">{{ $pkg->name }} ({{ $pkg->summary() }})</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:select wire:model="packageMethod" label="Paid by" class="w-28">
                            <flux:select.option value="card">Card</flux:select.option>
                            <flux:select.option value="cash">Cash</flux:select.option>
                            <flux:select.option value="other">Other</flux:select.option>
                        </flux:select>
                        <flux:button type="submit">Add</flux:button>
                    </form>
                    <flux:error name="packageId" />
                @endif
            </div>
        @endif

        {{-- Photos --}}
        <div>
            <flux:heading size="lg" class="mb-1">Photos</flux:heading>
            <flux:text class="mb-3 text-sm">Their cuts, colours or sets, so anyone on the team can do it the same way. Only your team can see these.</flux:text>
            <div class="flex flex-wrap items-end gap-3">
                @foreach ($customer->photos ?? [] as $i => $photo)
                    <figure class="relative w-28" wire:key="ph-{{ md5($photo['path']) }}">
                        <a href="{{ $customer->photoUrl($i) }}" target="_blank" rel="noopener"><img src="{{ $customer->photoUrl($i) }}" alt="{{ $photo['note'] ?? 'Photo' }}" loading="lazy" class="size-28 rounded-lg border border-zinc-200 object-cover dark:border-zinc-700" /></a>
                        <figcaption class="mt-1 truncate text-xs text-zinc-500" title="{{ $photo['note'] ?? '' }}">{{ $photo['note'] ?? \Carbon\Carbon::parse($photo['at'])->format('j M Y') }}</figcaption>
                        <button type="button" wire:click="removePhoto({{ $i }})" wire:confirm="Delete this photo?" class="absolute top-1 right-1 rounded-full bg-black/60 p-1 text-white hover:bg-black/80" aria-label="Delete photo"><flux:icon.x-mark variant="micro" /></button>
                    </figure>
                @endforeach
            </div>
            @if (count($customer->photos ?? []) < Customer::MAX_PHOTOS)
                <div class="mt-3 flex flex-wrap items-end gap-2">
                    <flux:input wire:model="photoNote" label="Note for the next photo (optional)" placeholder="e.g. #2 sides, scissors on top" class="min-w-64" />
                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-zinc-200 px-3 py-2 text-sm hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800">
                        <flux:icon.camera variant="mini" /> <span wire:loading.remove wire:target="newPhotos">Add photo</span><span wire:loading wire:target="newPhotos">Uploading…</span>
                        <input type="file" wire:model="newPhotos" accept="image/*" multiple class="sr-only" />
                    </label>
                </div>
                <flux:error name="newPhotos" />
                <flux:error name="newPhotos.*" />
            @endif
        </div>

        <div>
            <flux:heading size="lg" class="mb-3">Booking history</flux:heading>
            <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @forelse ($bookings as $booking)
                    <div class="flex items-center gap-4 p-3 text-sm" wire:key="h-{{ $booking->id }}">
                        <div class="w-36 shrink-0">{{ $booking->localStart()->format('D j M Y, H:i') }}</div>
                        <div class="min-w-0 flex-1">{{ $booking->serviceSummary() }} <span class="text-zinc-500">· {{ $booking->staff->name }}</span></div>
                        <div class="tabular-nums">{{ $booking->formattedPrice() }}</div>
                        <flux:badge size="sm" :color="$booking->status->color()">{{ $booking->status->label() }}</flux:badge>
                    </div>
                @empty
                    <div class="p-6 text-center text-sm text-zinc-500">No bookings yet.</div>
                @endforelse
            </div>
        </div>
        </div>
    </div>
</div>
