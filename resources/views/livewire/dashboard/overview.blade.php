<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Support\CurrentShop;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Overview')] class extends Component {
    public function with(): array
    {
        $shop = CurrentShop::getOrFail();
        $tz = $shop->timezone;
        $today = CarbonImmutable::now($tz)->startOfDay();
        $weekStart = $today->startOfWeek();
        $monthStart = $today->startOfMonth();

        $active = [BookingStatus::Confirmed->value, BookingStatus::Completed->value];
        $range = fn ($from, $to) => Booking::where('shop_id', $shop->id)->whereIn('status', $active)->whereBetween('starts_at', [$from->utc(), $to->utc()]);

        $staffRecord = $shop->staff()->where('user_id', auth()->id())->first();
        $onlyMine = ! CurrentShop::canManage() && $staffRecord;

        return [
            'shop' => $shop,
            'stats' => [
                ['Today', $range($today, $today->endOfDay())->count(), 'appointments'],
                ['This week', $range($weekStart, $weekStart->endOfWeek())->count(), 'appointments'],
                ['Revenue this month', $shop->formatMoney((int) $range($monthStart, $monthStart->endOfMonth())->sum('price')), 'booked value'],
                ['New clients', $shop->customers()->where('created_at', '>=', $monthStart->utc())->count(), 'this month'],
            ],
            'upcoming' => Booking::with('customer', 'service', 'staff')
                ->where('shop_id', $shop->id)
                ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::PendingPayment])
                ->where('starts_at', '>=', now())
                ->when($onlyMine, fn ($q) => $q->where('staff_id', $staffRecord->id))
                ->orderBy('starts_at')
                ->limit(8)
                ->get(),
            'checklist' => CurrentShop::canManage() ? [
                ['Add your services', $shop->services()->exists(), route('dashboard.services')],
                ['Add your team', $shop->staff()->exists(), route('dashboard.staff')],
                ['Set opening hours', $shop->openingHours()->exists(), route('dashboard.hours')],
                ['Connect Stripe for deposits', $shop->stripe_charges_enabled || $shop->deposit_type->value === 'none', route('dashboard.settings')],
                ['Publish your booking page', $shop->is_published, route('dashboard.settings')],
            ] : [],
        ];
    }
}; ?>

<div class="space-y-8">
    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
    @endif

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ $shop->name }}</flux:heading>
            <flux:subheading>{{ now($shop->timezone)->format('l j F') }}</flux:subheading>
        </div>
        <div class="flex gap-2">
            <flux:button icon="link" x-data x-on:click="navigator.clipboard.writeText('{{ $shop->bookingUrl() }}'); $el.querySelector('span').innerText = 'Copied!'">
                <span>Copy booking link</span>
            </flux:button>
            <flux:button variant="primary" icon="calendar-days" :href="route('dashboard.calendar')" wire:navigate>Open calendar</flux:button>
        </div>
    </div>

    @php $remaining = collect($checklist)->reject(fn ($c) => $c[1]); @endphp
    @if ($remaining->isNotEmpty())
        <div class="rounded-xl border border-violet-200 bg-violet-50 p-5 dark:border-violet-900 dark:bg-violet-950/30">
            <h2 class="font-semibold">Get ready to take bookings</h2>
            <ul class="mt-3 space-y-2 text-sm">
                @foreach ($checklist as [$label, $done, $url])
                    <li class="flex items-center gap-2">
                        @if ($done)
                            <flux:icon.check-circle variant="solid" class="size-5 text-green-500" />
                            <span class="text-zinc-500 line-through">{{ $label }}</span>
                        @else
                            <flux:icon.minus-circle class="size-5 text-zinc-400" />
                            <a href="{{ $url }}" class="font-medium underline" wire:navigate>{{ $label }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($stats as [$label, $value, $hint])
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">{{ $label }}</div>
                <div class="mt-1 text-3xl font-semibold tabular-nums">{{ $value }}</div>
                <div class="text-xs text-zinc-500">{{ $hint }}</div>
            </div>
        @endforeach
    </div>

    <div>
        <div class="mb-3 flex items-center justify-between">
            <flux:heading size="lg">Upcoming appointments</flux:heading>
            <flux:link :href="route('dashboard.bookings')" wire:navigate>View all</flux:link>
        </div>
        <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @forelse ($upcoming as $booking)
                <div class="flex items-center gap-4 p-4" wire:key="up-{{ $booking->id }}">
                    <div class="w-24 shrink-0 text-sm">
                        <div class="font-semibold">{{ $booking->localStart()->isToday() ? 'Today' : $booking->localStart()->format('D j M') }}</div>
                        <div class="text-zinc-500">{{ $booking->localStart()->format('H:i') }}</div>
                    </div>
                    <span class="size-2.5 shrink-0 rounded-full" style="background: {{ $booking->staff->color }}"></span>
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('dashboard.customers.show', $booking->customer) }}" class="font-medium hover:underline" wire:navigate>{{ $booking->customer->name }}</a>
                        <div class="text-sm text-zinc-500">{{ $booking->service->name }} · {{ $booking->staff->name }}</div>
                    </div>
                    <flux:badge size="sm" :color="$booking->status->color()">{{ $booking->status->label() }}</flux:badge>
                </div>
            @empty
                <div class="p-8 text-center text-sm text-zinc-500">No upcoming appointments yet. Share your booking link to get started.</div>
            @endforelse
        </div>
    </div>
</div>
