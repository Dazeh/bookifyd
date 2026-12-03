<?php

use App\Enums\BookingStatus;
use App\Exceptions\SlotUnavailableException;
use App\Models\Service;
use App\Models\Shop;
use App\Models\Staff;
use App\Models\WorkingHour;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Support\MainSite;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.public')] class extends Component {
    public Shop $shop;

    public string $step = 'services';

    #[Url(as: 'service', except: null)]
    public ?int $serviceId = null;

    /** null = not chosen yet, 0 = "anyone available". */
    public ?int $staffId = null;

    public ?string $date = null;

    public ?string $time = null;

    public int $weekOffset = 0;

    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $notes = '';

    public function mount(Shop $shop): void
    {
        $canPreview = Auth::user()?->canAccessShop($shop);
        abort_unless($shop->is_published || $canPreview, 404);

        $this->shop = $shop;

        if ($user = Auth::user()) {
            $this->name = $user->name;
            $this->email = $user->email;
            $this->phone = (string) $user->phone;
        }

        if ($this->serviceId && $this->service) {
            $this->selectService($this->serviceId);
        } else {
            $this->serviceId = null;
        }
    }

    public function rendering($view): void
    {
        $view->title($this->shop->name.' – Book online');
    }

    #[Computed]
    public function categories()
    {
        $services = $this->shop->services()->active()->whereHas('staff', fn ($q) => $q->bookable())->get();

        return $services->groupBy(fn (Service $s) => $s->service_category_id ?? 0)
            ->map(fn ($items, $catId) => [
                'name' => $catId ? $this->shop->serviceCategories->firstWhere('id', $catId)?->name : 'Services',
                'sort' => $catId ? $this->shop->serviceCategories->firstWhere('id', $catId)?->sort_order : PHP_INT_MAX,
                'services' => $items,
            ])
            ->sortBy('sort')
            ->values();
    }

    #[Computed]
    public function service(): ?Service
    {
        return $this->serviceId
            ? $this->shop->services()->active()->find($this->serviceId)
            : null;
    }

    #[Computed]
    public function staffOptions()
    {
        return $this->service
            ? app(AvailabilityService::class)->eligibleStaff($this->shop, $this->service)
            : collect();
    }

    #[Computed]
    public function selectedStaff(): ?Staff
    {
        return $this->staffId ? $this->staffOptions->firstWhere('id', $this->staffId) : null;
    }

    #[Computed]
    public function days(): array
    {
        $today = CarbonImmutable::now($this->shop->timezone)->startOfDay();
        $start = $today->addDays($this->weekOffset * 7);
        $last = $today->addDays($this->shop->max_advance_days);

        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $start->addDays($i);
            if ($d->lte($last)) {
                $dates[] = $d;
            }
        }

        $availability = $this->service
            ? app(AvailabilityService::class)->daysWithAvailability($this->shop, $this->service, $dates, $this->selectedStaff)
            : [];

        return collect($dates)->map(fn ($d) => [
            'date' => $d->format('Y-m-d'),
            'dow' => $d->format('D'),
            'day' => $d->format('j'),
            'month' => $d->format('M'),
            'available' => $availability[$d->format('Y-m-d')] ?? false,
        ])->all();
    }

    #[Computed]
    public function canGoForward(): bool
    {
        return ($this->weekOffset + 1) * 7 <= $this->shop->max_advance_days;
    }

    #[Computed]
    public function timeSlots(): array
    {
        if (! $this->service || ! $this->date) {
            return [];
        }

        $times = array_keys(app(AvailabilityService::class)->slots($this->shop, $this->service, $this->date, $this->selectedStaff));

        $groups = ['Morning' => [], 'Afternoon' => [], 'Evening' => []];
        foreach ($times as $t) {
            $hour = (int) substr($t, 0, 2);
            $groups[$hour < 12 ? 'Morning' : ($hour < 17 ? 'Afternoon' : 'Evening')][] = $t;
        }

        return array_filter($groups);
    }

    #[Computed]
    public function deposit(): int
    {
        return $this->service ? $this->shop->depositFor($this->service) : 0;
    }

    #[Computed]
    public function openingHours()
    {
        return $this->shop->openingHours->groupBy('day_of_week');
    }

    public function selectService(int $id): void
    {
        $this->serviceId = $id;
        unset($this->service, $this->staffOptions, $this->selectedStaff, $this->days, $this->timeSlots, $this->deposit);

        abort_unless($this->service, 404);

        $this->time = null;
        $this->date = null;

        if (! $this->shop->allow_staff_selection || $this->staffOptions->count() === 1) {
            $this->staffId = $this->staffOptions->count() === 1 ? $this->staffOptions->first()->id : 0;
            $this->goToTime();
        } else {
            $this->staffId = null;
            $this->step = 'staff';
        }
    }

    public function selectStaff(int $id): void
    {
        abort_unless($id === 0 || $this->staffOptions->contains('id', $id), 404);

        $this->staffId = $id;
        unset($this->selectedStaff);
        $this->goToTime();
    }

    public function selectDate(string $date): void
    {
        $this->date = CarbonImmutable::parse($date, $this->shop->timezone)->format('Y-m-d');
        $this->time = null;
    }

    public function selectTime(string $time): void
    {
        abort_unless(collect($this->timeSlots)->flatten()->contains($time), 404);

        $this->time = $time;
        $this->step = 'details';
    }

    public function changeWeek(int $delta): void
    {
        $this->weekOffset = max(0, $this->weekOffset + $delta);
        unset($this->days);
        $this->pickFirstAvailableDay();
    }

    public function back(): void
    {
        $this->step = match ($this->step) {
            'details' => 'time',
            'time' => $this->shop->allow_staff_selection && $this->staffOptions->count() > 1 ? 'staff' : 'services',
            default => 'services',
        };
    }

    public function login(): void
    {
        session()->put('url.intended', $this->shop->bookingUrl(array_filter(['service' => $this->serviceId])));
        // From a shop subdomain this is a different origin, so no wire:navigate.
        $this->redirect(MainSite::route('login'), navigate: ! config('booking.shop_domain'));
    }

    public function book(BookingService $bookings): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        abort_unless($this->service && $this->date && $this->time, 422);

        $key = 'book:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('time', 'Too many booking attempts. Please try again later.');

            return;
        }
        RateLimiter::hit($key, 3600);

        try {
            $booking = $bookings->book(
                shop: $this->shop,
                service: $this->service,
                staff: $this->selectedStaff,
                localStart: CarbonImmutable::parse($this->date.' '.$this->time, $this->shop->timezone),
                customerData: ['name' => $this->name, 'email' => $this->email, 'phone' => $this->phone],
                user: Auth::user(),
                notes: $this->notes ?: null,
            );
        } catch (SlotUnavailableException $e) {
            $this->time = null;
            $this->step = 'time';
            unset($this->timeSlots, $this->days);
            $this->addError('time', $e->getMessage());

            return;
        }

        if (Auth::check() && ! Auth::user()->phone) {
            Auth::user()->update(['phone' => $this->phone]);
        }

        if ($booking->status === BookingStatus::PendingPayment) {
            $this->redirect(MainSite::route('booking.pay', $booking));

            return;
        }

        $this->redirect(MainSite::route('booking.show', $booking), navigate: ! config('booking.shop_domain'));
    }

    private function goToTime(): void
    {
        $this->step = 'time';
        $this->weekOffset = 0;
        unset($this->days, $this->timeSlots);
        $this->pickFirstAvailableDay();
    }

    private function pickFirstAvailableDay(): void
    {
        $this->date = collect($this->days)->firstWhere('available', true)['date'] ?? ($this->days[0]['date'] ?? null);
        $this->time = null;
        unset($this->timeSlots);
    }
}; ?>

<div>
    @unless ($shop->is_published)
        <div class="bg-amber-100 px-4 py-2 text-center text-sm text-amber-900">
            Preview – this page isn't public yet. Publish it from <a class="underline" href="{{ MainSite::route('dashboard.settings') }}">Settings</a>.
        </div>
    @endunless

    {{-- Shop header --}}
    <section class="border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-950">
        <div class="mx-auto flex max-w-6xl flex-col gap-5 px-4 py-8 sm:flex-row sm:items-center">
            @if ($shop->logoUrl())
                <img src="{{ $shop->logoUrl() }}" alt="" class="size-20 rounded-xl object-cover" />
            @else
                <div class="flex size-20 items-center justify-center rounded-xl bg-zinc-900 text-2xl font-bold text-white dark:bg-zinc-200 dark:text-zinc-900">{{ $shop->initials() }}</div>
            @endif
            <div class="min-w-0 flex-1">
                <h1 class="text-3xl font-bold">{{ $shop->name }}</h1>
                <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-zinc-500">
                    @if ($shop->fullAddress())
                        <span class="flex items-center gap-1"><flux:icon.map-pin class="size-4" /> {{ $shop->fullAddress() }}</span>
                    @endif
                    @if ($shop->phone)
                        <a href="tel:{{ $shop->phone }}" class="flex items-center gap-1"><flux:icon.phone class="size-4" /> {{ $shop->phone }}</a>
                    @endif
                </div>
            </div>
        </div>
    </section>

    <div class="mx-auto grid max-w-6xl gap-8 px-4 py-8 lg:grid-cols-[1fr_340px]">
        <div>
            {{-- Progress --}}
            @if ($step !== 'services')
                <div class="mb-6 flex items-center gap-3">
                    <flux:button size="sm" variant="ghost" icon="arrow-left" wire:click="back">Back</flux:button>
                    <ol class="flex items-center gap-2 text-sm text-zinc-500">
                        @foreach (['services' => 'Service', 'staff' => 'Professional', 'time' => 'Time', 'details' => 'Confirm'] as $key => $label)
                            @continue($key === 'staff' && (! $shop->allow_staff_selection || $this->staffOptions->count() < 2))
                            <li @class(['font-semibold text-zinc-900 dark:text-white' => $step === $key])>{{ $label }}</li>
                            @if ($key !== 'details') <li aria-hidden="true">›</li> @endif
                        @endforeach
                    </ol>
                </div>
            @endif

            {{-- Step 1: services --}}
            @if ($step === 'services')
                @if ($shop->description)
                    <p class="mb-8 whitespace-pre-line text-zinc-600 dark:text-zinc-300">{{ $shop->description }}</p>
                @endif

                <h2 class="mb-4 text-xl font-semibold">Choose a service</h2>

                @forelse ($this->categories as $category)
                    <div class="mb-8">
                        <h3 class="mb-2 text-sm font-semibold uppercase tracking-wide text-zinc-500">{{ $category['name'] }}</h3>
                        <div class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-800">
                            @foreach ($category['services'] as $service)
                                <button type="button" wire:click="selectService({{ $service->id }})" wire:key="svc-{{ $service->id }}"
                                    class="flex w-full items-center gap-4 p-4 text-left hover:bg-zinc-50 dark:hover:bg-zinc-700/50">
                                    <div class="min-w-0 flex-1">
                                        <div class="font-medium">{{ $service->name }}</div>
                                        <div class="text-sm text-zinc-500">{{ $service->formattedDuration() }}</div>
                                        @if ($service->description)
                                            <div class="mt-1 line-clamp-2 text-sm text-zinc-500">{{ $service->description }}</div>
                                        @endif
                                    </div>
                                    <div class="text-right font-semibold">{{ $service->formattedPrice() }}</div>
                                    <flux:badge size="sm">Book</flux:badge>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <flux:callout icon="information-circle">This business hasn't added any bookable services yet.</flux:callout>
                @endforelse
            @endif

            {{-- Step 2: staff --}}
            @if ($step === 'staff')
                <h2 class="mb-4 text-xl font-semibold">Choose a professional</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <button type="button" wire:click="selectStaff(0)" class="flex items-center gap-3 rounded-xl border border-zinc-200 bg-white p-4 text-left hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-800">
                        <div class="flex size-12 items-center justify-center rounded-full bg-violet-100 text-violet-600 dark:bg-violet-500/10"><flux:icon.sparkles class="size-6" /></div>
                        <div>
                            <div class="font-medium">Anyone available</div>
                            <div class="text-sm text-zinc-500">Most availability</div>
                        </div>
                    </button>
                    @foreach ($this->staffOptions as $member)
                        <button type="button" wire:click="selectStaff({{ $member->id }})" wire:key="staff-{{ $member->id }}" class="flex items-center gap-3 rounded-xl border border-zinc-200 bg-white p-4 text-left hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-800">
                            <div class="flex size-12 items-center justify-center rounded-full text-sm font-semibold text-white" style="background: {{ $member->color }}">{{ $member->initials() }}</div>
                            <div>
                                <div class="font-medium">{{ $member->name }}</div>
                                @if ($member->title) <div class="text-sm text-zinc-500">{{ $member->title }}</div> @endif
                            </div>
                        </button>
                    @endforeach
                </div>
            @endif

            {{-- Step 3: date & time --}}
            @if ($step === 'time')
                <h2 class="mb-4 text-xl font-semibold">Select a date and time</h2>

                <div class="mb-6 flex items-center gap-2">
                    <flux:button size="sm" variant="ghost" icon="chevron-left" wire:click="changeWeek(-1)" :disabled="$weekOffset === 0" aria-label="Previous week" />
                    <div class="grid flex-1 grid-cols-7 gap-1.5">
                        @foreach ($this->days as $day)
                            <button type="button" wire:key="day-{{ $day['date'] }}" wire:click="selectDate('{{ $day['date'] }}')" @disabled(! $day['available'])
                                @class([
                                    'flex flex-col items-center rounded-xl border py-2 text-sm transition',
                                    'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' => $date === $day['date'],
                                    'border-zinc-200 bg-white hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-800' => $date !== $day['date'] && $day['available'],
                                    'cursor-not-allowed border-transparent text-zinc-300 line-through dark:text-zinc-600' => ! $day['available'],
                                ])>
                                <span class="text-xs">{{ $day['dow'] }}</span>
                                <span class="text-lg font-semibold">{{ $day['day'] }}</span>
                                <span class="text-xs">{{ $day['month'] }}</span>
                            </button>
                        @endforeach
                    </div>
                    <flux:button size="sm" variant="ghost" icon="chevron-right" wire:click="changeWeek(1)" :disabled="! $this->canGoForward" aria-label="Next week" />
                </div>

                <flux:error name="time" class="mb-4" />

                <div wire:loading.class="opacity-50" wire:target="selectDate,changeWeek">
                    @forelse ($this->timeSlots as $period => $times)
                        <div class="mb-5">
                            <h3 class="mb-2 text-sm font-medium text-zinc-500">{{ $period }}</h3>
                            <div class="grid grid-cols-3 gap-2 sm:grid-cols-5">
                                @foreach ($times as $t)
                                    <button type="button" wire:key="t-{{ $t }}" wire:click="selectTime('{{ $t }}')"
                                        class="rounded-lg border border-zinc-200 bg-white py-2 text-sm font-medium hover:border-zinc-900 hover:bg-zinc-900 hover:text-white dark:border-zinc-700 dark:bg-zinc-800 dark:hover:bg-white dark:hover:text-zinc-900">
                                        {{ $t }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <div class="rounded-xl border border-dashed border-zinc-300 p-8 text-center text-zinc-500 dark:border-zinc-700">
                            No availability on this day. Try another date{{ $staffId ? ' or choose "Anyone available"' : '' }}.
                        </div>
                    @endforelse
                </div>
            @endif

            {{-- Step 4: details --}}
            @if ($step === 'details')
                <h2 class="mb-4 text-xl font-semibold">Your details</h2>

                @guest
                    <flux:callout icon="user" class="mb-6">
                        <flux:callout.text>
                            Have an account? <flux:link wire:click="login" class="cursor-pointer">Log in</flux:link> to manage all your bookings in one place. Otherwise just fill in your details.
                        </flux:callout.text>
                    </flux:callout>
                @endguest

                <form wire:submit="book" class="space-y-5">
                    <flux:input wire:model="name" label="Full name" autocomplete="name" required />
                    <div class="grid gap-5 sm:grid-cols-2">
                        <flux:input wire:model="email" type="email" label="Email" autocomplete="email" required />
                        <flux:input wire:model="phone" type="tel" label="Mobile number" autocomplete="tel" required />
                    </div>
                    <flux:textarea wire:model="notes" label="Notes for the barber (optional)" rows="3" placeholder="e.g. skin fade, keep length on top" />

                    <flux:text class="text-sm">
                        Free cancellation up to {{ $shop->cancellation_notice_hours }} hours before your appointment.
                        @if ($this->deposit > 0)
                            A deposit of <strong>{{ $shop->formatMoney($this->deposit) }}</strong> is taken now to secure your booking and deducted from your bill.
                        @endif
                    </flux:text>

                    <flux:button type="submit" variant="primary" class="w-full">
                        <span wire:loading.remove wire:target="book">{{ $this->deposit > 0 ? 'Continue to pay '.$shop->formatMoney($this->deposit).' deposit' : 'Confirm booking' }}</span>
                        <span wire:loading wire:target="book">Booking…</span>
                    </flux:button>
                </form>
            @endif
        </div>

        {{-- Sidebar --}}
        <aside class="space-y-6">
            @if ($this->service)
                <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800 lg:sticky lg:top-20">
                    <h3 class="font-semibold">Your booking</h3>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between gap-4">
                            <dt>{{ $this->service->name }}<span class="block text-zinc-500">{{ $this->service->formattedDuration() }}</span></dt>
                            <dd class="font-medium">{{ $this->service->formattedPrice() }}</dd>
                        </div>
                        @if ($staffId !== null)
                            <div class="flex justify-between gap-4"><dt class="text-zinc-500">With</dt><dd>{{ $this->selectedStaff?->name ?? 'Anyone available' }}</dd></div>
                        @endif
                        @if ($date && $time)
                            <div class="flex justify-between gap-4"><dt class="text-zinc-500">When</dt><dd>{{ \Carbon\Carbon::parse($date)->format('D j M') }}, {{ $time }}</dd></div>
                        @endif
                        @if ($this->deposit > 0)
                            <div class="flex justify-between gap-4 border-t border-zinc-200 pt-3 dark:border-zinc-700"><dt>Deposit due now</dt><dd class="font-semibold">{{ $shop->formatMoney($this->deposit) }}</dd></div>
                            <div class="flex justify-between gap-4 text-zinc-500"><dt>Pay in shop</dt><dd>{{ $shop->formatMoney($this->service->price - $this->deposit) }}</dd></div>
                        @endif
                    </dl>
                </div>
            @endif

            @if ($this->openingHours->isNotEmpty())
                <div class="rounded-xl border border-zinc-200 bg-white p-5 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                    <h3 class="mb-3 font-semibold">Opening hours</h3>
                    <dl class="space-y-1.5">
                        @foreach (WorkingHour::DAYS as $dow => $dayName)
                            <div class="flex justify-between">
                                <dt>{{ $dayName }}</dt>
                                <dd class="text-zinc-500">
                                    @if ($this->openingHours->has($dow))
                                        {{ $this->openingHours[$dow]->map(fn ($h) => substr($h->starts_at, 0, 5).'–'.substr($h->ends_at, 0, 5))->implode(', ') }}
                                    @else
                                        Closed
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endif
        </aside>
    </div>
</div>
