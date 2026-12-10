<?php

use App\Enums\BookingStatus;
use App\Models\Customer;
use App\Support\CurrentShop;
use Flux\Flux;
use Livewire\Volt\Component;

new class extends Component {
    public Customer $customer;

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
        $this->marketing_opt_in = $customer->marketing_opt_in;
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
        ]);

        $data['email'] = $data['email'] ? strtolower($data['email']) : null;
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
            <flux:checkbox wire:model="marketing_opt_in" label="Happy to receive offers" />
            <flux:button type="submit" variant="primary">Save</flux:button>
        </form>

        <div>
            <flux:heading size="lg" class="mb-3">Booking history</flux:heading>
            <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @forelse ($bookings as $booking)
                    <div class="flex items-center gap-4 p-3 text-sm" wire:key="h-{{ $booking->id }}">
                        <div class="w-36 shrink-0">{{ $booking->localStart()->format('D j M Y, H:i') }}</div>
                        <div class="min-w-0 flex-1">{{ $booking->serviceSummary() }} <span class="text-zinc-500">· {{ $booking->staff->name }}</span></div>
                        <div class="tabular-nums">{{ $shop->formatMoney($booking->price) }}</div>
                        <flux:badge size="sm" :color="$booking->status->color()">{{ $booking->status->label() }}</flux:badge>
                    </div>
                @empty
                    <div class="p-6 text-center text-sm text-zinc-500">No bookings yet.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
