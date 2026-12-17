<?php

use App\Models\Service;
use App\Models\Shop;
use App\Models\Staff;
use App\Services\AvailabilityService;
use App\Services\Waitlist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Livewire\Volt\Component;

/**
 * The "Join the waitlist" section on a shop's website: pick a service and a day, and get emailed
 * when a time opens up (App\Services\Waitlist). If the day isn't actually full, they're sent to book.
 */
new class extends Component {
    #[Locked]
    public Shop $shop;

    #[Reactive]
    public string $button = 'Join the waitlist';

    /** In the website builder's preview: the form shows but saves nothing. */
    #[Locked]
    public bool $preview = false;

    public ?int $serviceId = null;
    public ?int $staffId = null;
    public string $date = '';
    public string $name = '';
    public string $email = '';
    public string $phone = '';

    /** Left empty by people; bots fill it in. */
    public string $website = '';

    public bool $joined = false;

    /** Set when the day they picked has free times after all. */
    public ?string $bookUrl = null;

    public function mount(): void
    {
        $this->name = (string) auth()->user()?->name;
        $this->email = (string) auth()->user()?->email;
        $this->serviceId = $this->services->first()?->id;
        $this->date = CarbonImmutable::now($this->shop->timezone)->addDay()->toDateString();
    }

    #[Computed]
    public function services()
    {
        return $this->shop->services()->active()->bookableAlone()->orderBy('sort_order')->orderBy('name')->get();
    }

    #[Computed]
    public function service(): ?Service
    {
        return $this->services->firstWhere('id', $this->serviceId);
    }

    /** People they can ask for, when the shop lets clients choose. */
    #[Computed]
    public function staffOptions()
    {
        return $this->shop->allow_staff_selection && $this->service
            ? app(AvailabilityService::class)->eligibleStaff($this->shop, $this->service)
            : collect();
    }

    public function updatedServiceId(): void
    {
        $this->staffId = null;
        $this->bookUrl = null;
        unset($this->service, $this->staffOptions);
    }

    public function updatedDate(): void
    {
        $this->bookUrl = null;
    }

    public function lastDate(): string
    {
        return CarbonImmutable::now($this->shop->timezone)->addDays(max(1, (int) $this->shop->max_advance_days))->toDateString();
    }

    public function join(Waitlist $waitlist, AvailabilityService $availability): void
    {
        if ($this->preview || ! $this->shop->waitlist_enabled) {
            return;
        }

        $today = CarbonImmutable::now($this->shop->timezone)->toDateString();
        $this->validate([
            'serviceId' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today, 'before_or_equal:'.$this->lastDate()],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
        ], [
            'date.after_or_equal' => 'Choose a day from today on.',
            'date.before_or_equal' => 'Bookings only open '.$this->shop->max_advance_days.' days ahead. Choose an earlier day.',
        ]);

        $service = $this->service ?? abort(422);
        $staff = $this->staffId ? $this->staffOptions->firstWhere('id', $this->staffId) : null;

        // Not full after all: no need to wait, just book.
        if ($availability->slots($this->shop, $service, $this->date, $staff) !== []) {
            $this->bookUrl = $this->shop->serviceUrl($service).'?'.http_build_query(array_filter(['date' => $this->date, 'staff' => $staff?->id]));

            return;
        }

        // Nobody works that day (closed, or on holiday): there's nothing to wait for.
        $people = $staff ? collect([$staff]) : $availability->eligibleStaff($this->shop, $service);
        $day = CarbonImmutable::parse($this->date, $this->shop->timezone);
        if ($people->isEmpty() || collect($availability->workingWindows($this->shop, $people, $day))->flatten(1)->isEmpty()) {
            $this->addError('date', ($staff ? $staff->name.' isn\'t' : 'We\'re not').' working that day. Choose another day.');

            return;
        }

        $key = 'waitlist:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('email', 'Too many attempts. Please try again later.');

            return;
        }
        RateLimiter::hit($key, 3600);

        if ($this->website === '') {
            $waitlist->join($this->shop, $service, $staff instanceof Staff ? $staff : null, $this->date, trim($this->name), $this->email, trim($this->phone) ?: null, auth()->user());
        }
        $this->joined = true;
    }
}; ?>

<div>
    @if ($joined)
        <div class="rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6 text-center text-(--site-text)" role="status">
            <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-(--btn) text-(--btn-fg)"><flux:icon.bell-alert class="size-6" /></div>
            <p class="mt-3 text-lg font-semibold">You're on the waitlist</p>
            <p class="mt-1 text-(--site-muted)">If a time opens up on {{ \Carbon\Carbon::parse($date)->format('l j F') }}, we'll email {{ $email }} straight away.</p>
        </div>
    @else
        <form wire:submit="join" class="space-y-5">
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:select wire:model.live="serviceId" label="Service">
                    @foreach ($this->services as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model.live="date" type="date" label="Day" required :min="now($shop->timezone)->toDateString()" :max="$this->lastDate()" />
            </div>
            @if ($this->staffOptions->count() > 1)
                <flux:select wire:model="staffId" label="With">
                    <flux:select.option value="">Anyone</flux:select.option>
                    @foreach ($this->staffOptions as $person)
                        <flux:select.option :value="$person->id">{{ $person->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            @if ($bookUrl)
                <div class="rounded-(--site-radius) border border-(--btn) bg-(--site-surface) p-4 text-(--site-text)" role="status">
                    <p class="font-semibold">Good news: there are free times that day.</p>
                    <a href="{{ $bookUrl }}" class="mt-3 inline-block rounded-(--site-radius) bg-(--btn) px-4 py-2 text-sm font-semibold text-(--btn-fg) hover:opacity-90">See the times and book</a>
                </div>
            @endif

            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="name" label="Your name" autocomplete="name" required maxlength="120" />
                <flux:input wire:model="email" type="email" label="Email" autocomplete="email" required maxlength="255" />
            </div>
            <flux:input wire:model="phone" type="tel" label="Phone (optional)" autocomplete="tel" maxlength="40" />

            {{-- Honeypot: hidden from people. --}}
            <div class="hidden" aria-hidden="true">
                <label>Website <input type="text" wire:model="website" tabindex="-1" autocomplete="off" /></label>
            </div>

            <button type="submit" class="w-full rounded-(--site-radius) bg-(--btn) px-4 py-3 text-sm font-semibold text-(--btn-fg) transition hover:opacity-90 disabled:opacity-60 sm:w-auto sm:px-6"
                wire:loading.attr="disabled" wire:target="join" @disabled($preview)>
                {{ $button }}
            </button>
            @if ($preview)
                <p class="text-xs text-(--site-muted)">This is a preview: the form works on your live website.</p>
            @else
                <p class="text-xs text-(--site-muted)">We'll only use your details to tell you about a free time. See our <a href="{{ \App\Support\MainSite::route('privacy') }}" class="underline" target="_blank" rel="noopener">privacy policy</a>.</p>
            @endif
        </form>
    @endif
</div>
