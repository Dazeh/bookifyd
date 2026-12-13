<?php

use App\Enums\DepositType;
use App\Models\Shop;
use App\Services\StripeService;
use App\Support\CurrentShop;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Title('Settings')] class extends Component {
    use WithFileUploads;

    // Profile
    public string $name = '';
    public string $slug = '';
    public string $business_type = 'barber';
    public string $description = '';
    public string $phone = '';
    public string $email = '';
    public string $address_line1 = '';
    public string $address_line2 = '';
    public string $city = '';
    public string $postcode = '';
    public string $timezone = 'Europe/London';
    public string $currency = 'gbp';
    public $logo;

    // Website
    public string $tagline = '';
    public string $instagram_url = '';
    public string $facebook_url = '';
    public string $tiktok_url = '';

    // Booking rules
    public int $slot_interval = 15;
    public int $min_notice_minutes = 60;
    public int $max_advance_days = 60;
    public int $cancellation_notice_hours = 24;
    public bool $allow_staff_selection = true;
    public bool $require_login = false;
    public bool $booking_photos = false;
    public bool $sms_reminders = true;
    public string $sms_sender = '';

    // Deposits
    public string $deposit_type = 'none';
    public string $deposit_fixed = '';
    public int $deposit_percent = 20;
    public int $deposit_no_show_threshold = 0;

    // "Save card only" fees: type is 'fixed' (an amount like 10 or 7.50) or 'percent' (of the price). Blank = off.
    public array $fees = [
        'no_show' => ['type' => 'fixed', 'value' => ''],
        'late_cancel' => ['type' => 'fixed', 'value' => ''],
        'late_arrival' => ['type' => 'fixed', 'value' => ''],
    ];

    // Client follow-ups
    public bool $review_requests = true;
    public int $rebook_reminder_weeks = 0;
    public bool $waitlist_enabled = true;
    public bool $tips_enabled = false;
    public bool $birthday_messages = false;
    public string $birthday_offer = '';

    /** Questions clients answer when they book: [['question' => ..., 'required' => bool, 'new_only' => bool], ...]. */
    public array $questions = [];

    public const MAX_QUESTIONS = 5;

    public bool $is_published = false;

    #[Computed]
    public function shop(): Shop
    {
        return CurrentShop::getOrFail();
    }

    public function mount(): void
    {
        $shop = $this->shop;

        foreach (['name', 'slug', 'business_type', 'timezone', 'currency', 'slot_interval', 'min_notice_minutes', 'max_advance_days', 'cancellation_notice_hours', 'allow_staff_selection', 'require_login', 'booking_photos', 'is_published', 'sms_reminders', 'deposit_no_show_threshold', 'review_requests', 'rebook_reminder_weeks', 'waitlist_enabled', 'tips_enabled', 'birthday_messages'] as $field) {
            $this->{$field} = $shop->{$field};
        }
        foreach (['description', 'phone', 'email', 'address_line1', 'address_line2', 'city', 'postcode', 'tagline', 'instagram_url', 'facebook_url', 'tiktok_url', 'sms_sender', 'birthday_offer'] as $field) {
            $this->{$field} = (string) $shop->{$field};
        }

        $this->questions = $shop->bookingQuestions();
        $this->deposit_type = $shop->deposit_type->value;
        if ($shop->deposit_type === DepositType::Fixed) {
            $this->deposit_fixed = Money::toMajor($shop->deposit_value);
        }
        if ($shop->deposit_type === DepositType::Percent) {
            $this->deposit_percent = $shop->deposit_value;
        }
        foreach (array_keys($this->fees) as $fee) {
            $type = $shop->{"{$fee}_fee_type"} === 'percent' ? 'percent' : 'fixed';
            $value = (int) $shop->{"{$fee}_fee_value"};
            $this->fees[$fee] = ['type' => $type, 'value' => $value ? ($type === 'percent' ? (string) $value : Money::toMajor($value)) : ''];
        }
    }

    public function saveProfile(): void
    {
        $shop = $this->shop;
        $this->slug = Str::slug($this->slug);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => Shop::slugRules($shop->id),
            'business_type' => ['required', Rule::in(array_keys($this->businessTypes()))],
            'description' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'timezone' => ['required', 'timezone'],
            'currency' => ['required', Rule::in(['gbp', 'eur', 'usd', 'aud', 'cad'])],
            'logo' => ['nullable', 'image', 'max:2048'],
        ]);

        unset($data['logo']);
        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);

        if ($this->logo) {
            $data['logo_path'] = $this->logo->store('logos', 'public');
            $this->logo = null;
        }

        $shop->update($data);
        Flux::toast(variant: 'success', text: 'Business details saved.');
    }

    public function saveWebsite(): void
    {
        $data = $this->validate([
            'tagline' => ['nullable', 'string', 'max:120'],
            'instagram_url' => ['nullable', 'url:https', 'max:255'],
            'facebook_url' => ['nullable', 'url:https', 'max:255'],
            'tiktok_url' => ['nullable', 'url:https', 'max:255'],
        ], [
            '*.url' => 'Enter the full link, starting with https://',
        ]);

        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);

        $this->shop->update($data);
        Flux::toast(variant: 'success', text: 'Website saved.');
    }

    protected function messages(): array
    {
        return [
            'logo.image' => 'Your logo must be an image (JPG, PNG, GIF or WebP).',
            'logo.max' => 'Your logo must be 2 MB or smaller.',
        ];
    }

    // Check uploads as soon as they're picked, so a wrong file shows an error rather than a broken preview.
    public function updatedLogo(): void
    {
        $this->validateOnly('logo', ['logo' => ['nullable', 'image', 'max:2048']]);
    }

    public function saveRules(): void
    {
        $this->validate([
            'slot_interval' => ['required', 'integer', Rule::in(Shop::SLOT_INTERVALS)],
            'min_notice_minutes' => ['required', 'integer', 'min:0', 'max:20160'],
            'max_advance_days' => ['required', 'integer', 'min:1', 'max:365'],
            'cancellation_notice_hours' => ['required', 'integer', 'min:0', 'max:336'],
            'allow_staff_selection' => ['boolean'],
            'require_login' => ['boolean'],
            'booking_photos' => ['boolean'],
            'sms_reminders' => ['boolean'],
            'sms_sender' => ['nullable', 'string', 'max:11', 'regex:/^(?=.*[A-Za-z])[A-Za-z0-9 ]+$/'],
            'questions' => ['array', 'max:'.self::MAX_QUESTIONS],
            'questions.*.question' => ['nullable', 'string', 'max:160'],
            'questions.*.required' => ['boolean'],
            'questions.*.new_only' => ['boolean'],
        ], ['sms_sender.regex' => 'Use letters, numbers and spaces only, with at least one letter.'], ['questions.*.question' => 'question']);

        $this->questions = collect($this->questions)->filter(fn ($q) => filled(trim($q['question'] ?? '')))
            ->map(fn ($q) => ['question' => trim($q['question']), 'required' => (bool) ($q['required'] ?? false), 'new_only' => (bool) ($q['new_only'] ?? false)])
            ->values()->all();

        $this->shop->update([
            'slot_interval' => $this->slot_interval,
            'min_notice_minutes' => $this->min_notice_minutes,
            'max_advance_days' => $this->max_advance_days,
            'cancellation_notice_hours' => $this->cancellation_notice_hours,
            'allow_staff_selection' => $this->allow_staff_selection,
            'require_login' => $this->require_login,
            'booking_photos' => $this->booking_photos,
            'sms_reminders' => $this->sms_reminders,
            'sms_sender' => trim($this->sms_sender) ?: null,
            'booking_questions' => $this->questions ?: null,
        ]);

        Flux::toast(variant: 'success', text: 'Booking rules saved.');
    }

    public function saveDeposits(): void
    {
        $this->validate([
            'deposit_type' => ['required', Rule::enum(DepositType::class)],
            'deposit_fixed' => ['required_if:deposit_type,fixed', 'nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'deposit_percent' => ['required_if:deposit_type,percent', 'integer', 'min:1', 'max:100'],
            'deposit_no_show_threshold' => ['required', 'integer', Rule::in(array_keys(self::DEPOSIT_WHO))],
            'fees.*.type' => ['required', Rule::in(['fixed', 'percent'])],
            'fees.*.value' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
        ], ['deposit_fixed.regex' => 'Enter an amount like 5 or 7.50.', 'fees.*.value.regex' => 'Enter a number like 10 or 7.50, or leave it blank.']);

        foreach ($this->fees as $fee => $setting) {
            if ($setting['type'] === 'percent' && $setting['value'] !== '' && ((float) $setting['value'] > 100 || floor((float) $setting['value']) != (float) $setting['value'])) {
                $this->addError("fees.{$fee}.value", 'Enter a whole percentage from 1 to 100.');
            }
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $type = DepositType::from($this->deposit_type);

        $this->shop->update([
            'deposit_type' => $type,
            'deposit_value' => match ($type) {
                DepositType::Fixed => Money::toMinor($this->deposit_fixed),
                DepositType::Percent => $this->deposit_percent,
                default => 0,
            },
            'deposit_no_show_threshold' => $this->deposit_no_show_threshold,
            ...collect($this->fees)->flatMap(fn ($setting, $fee) => [
                "{$fee}_fee_type" => $setting['type'],
                "{$fee}_fee_value" => $setting['value'] === '' ? 0 : ($setting['type'] === 'percent' ? (int) $setting['value'] : Money::toMinor($setting['value'])),
            ])->all(),
        ]);

        Flux::toast(variant: 'success', text: $type === DepositType::None || $this->shop->canTakePayments()
            ? 'Saved.'
            : 'Saved. Connect Stripe to start using it.');
    }

    /** Who's asked for the deposit: everyone, or only clients who've missed appointments before. */
    public const DEPOSIT_WHO = [
        0 => 'Everyone who books online',
        1 => "Only clients who've missed an appointment before",
        2 => "Only clients who've missed 2 or more",
        3 => "Only clients who've missed 3 or more",
    ];

    public const REBOOK_WEEKS = [0, 2, 3, 4, 5, 6, 8, 10, 12];

    public function addQuestion(): void
    {
        if (count($this->questions) < self::MAX_QUESTIONS) {
            $this->questions[] = ['question' => '', 'required' => false, 'new_only' => false];
        }
    }

    public function removeQuestion(int $index): void
    {
        unset($this->questions[$index]);
        $this->questions = array_values($this->questions);
    }

    public function saveFollowUps(): void
    {
        $this->validate([
            'review_requests' => ['boolean'],
            'rebook_reminder_weeks' => ['required', 'integer', Rule::in(self::REBOOK_WEEKS)],
            'waitlist_enabled' => ['boolean'],
            'tips_enabled' => ['boolean'],
            'birthday_messages' => ['boolean'],
            'birthday_offer' => ['nullable', 'string', 'max:160'],
        ]);

        $this->shop->update([
            'tips_enabled' => $this->tips_enabled,
            'birthday_messages' => $this->birthday_messages,
            'birthday_offer' => trim($this->birthday_offer) ?: null,
            'review_requests' => $this->review_requests,
            'rebook_reminder_weeks' => $this->rebook_reminder_weeks,
            'waitlist_enabled' => $this->waitlist_enabled,
        ]);

        Flux::toast(variant: 'success', text: 'Follow-ups saved.');
    }

    /** The Stripe box connected (or lost) the account in another tab: re-read the shop. */
    #[On('stripe-status-changed')]
    public function stripeChanged(): void
    {
        unset($this->shop);
    }

    public function togglePublished(): void
    {
        $this->is_published = ! $this->is_published;
        $this->shop->update(['is_published' => $this->is_published]);

        Flux::toast(variant: 'success', text: $this->is_published ? 'Your website is live!' : 'Website hidden.');
    }

    /** Types on offer, plus this shop's own if admins have since hidden it (so saving doesn't change it). */
    public function businessTypes(): array
    {
        $types = \App\Models\BusinessType::names();
        $current = $this->shop()->business_type;

        return isset($types[$current]) ? $types : $types + [$current => $this->shop()->typeName()];
    }

    public function with(): array
    {
        return [
            'stripeEnabled' => app(StripeService::class)->enabled(),
        ];
    }
}; ?>


@php
    $shop = $this->shop;
    $connected = $stripeEnabled && $shop->stripe_charges_enabled;
    $stripeStarted = (bool) $shop->stripe_account_id;
    $depositsOn = $shop->deposit_type !== DepositType::None;
    $nav = [
        'status' => ['Website status', 'globe-alt'],
        'payments' => ['Payments & deposits', 'banknotes'],
        'details' => ['Business details', 'building-storefront'],
        'website' => ['Your website', 'window'],
        'google' => ['Book on Google', 'map-pin'],
        'rules' => ['Booking rules', 'calendar-days'],
        'follow-ups' => ['Client follow-ups', 'envelope'],
    ];
    $card = 'scroll-mt-6 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900';
    $cardHead = 'border-b border-zinc-200 px-5 py-4 dark:border-zinc-700';
    $cardFoot = 'flex justify-end border-t border-zinc-200 bg-zinc-50 px-5 py-3 dark:border-zinc-700 dark:bg-zinc-800/50';
@endphp

<div class="lg:grid lg:grid-cols-[13rem_1fr] lg:gap-10">
    {{-- Jump to a section --}}
    <nav class="hidden lg:block" aria-label="Settings sections">
        <div class="sticky top-6 space-y-1">
            <flux:heading size="xl" class="mb-4">Settings</flux:heading>
            @foreach ($nav as $id => [$label, $icon])
                <a href="#{{ $id }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white">
                    <flux:icon :icon="$icon" variant="mini" class="text-zinc-400" />
                    <span class="flex-1">{{ $label }}</span>
                    @if ($id === 'payments' && $stripeEnabled && ! $connected)
                        <span class="size-2 rounded-full bg-amber-500" title="Stripe isn't connected"></span>
                    @endif
                </a>
            @endforeach
        </div>
    </nav>

    <div class="max-w-3xl space-y-8">
        <flux:heading size="xl" class="lg:hidden">Settings</flux:heading>

        @if (session('status'))
            <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
        @endif
        @if (session('error'))
            <flux:callout variant="danger" icon="x-circle" :heading="session('error')" />
        @endif

        {{-- Deposits are switched on but can't be taken yet: say so at the top, where it's seen. --}}
        @if ($stripeEnabled && $depositsOn && ! $connected)
            <flux:callout variant="warning" icon="exclamation-triangle" heading="Connect Stripe to start taking deposits">
                <flux:callout.text>You've asked for deposits, but clients are booking without paying one until Stripe is connected.</flux:callout.text>
                <x-slot name="actions">
                    <flux:button size="sm" variant="primary" href="#payments">{{ $stripeStarted ? 'Finish Stripe setup' : 'Connect Stripe' }}</flux:button>
                </x-slot>
            </flux:callout>
        @endif

        {{-- Publish --}}
        <section id="status" class="{{ $card }} flex flex-wrap items-center justify-between gap-4 p-5">
            <div>
                <flux:heading size="lg">Website {!! $is_published ? '<span class="text-green-600">is live</span>' : '<span class="text-zinc-500">is hidden</span>' !!}</flux:heading>
                <flux:link :href="$shop->bookingUrl()" target="_blank" class="text-sm">{{ $shop->bookingUrl() }}</flux:link>
            </div>
            <flux:button :variant="$is_published ? 'ghost' : 'primary'" wire:click="togglePublished">{{ $is_published ? 'Unpublish' : 'Publish website' }}</flux:button>
        </section>

        {{-- Payments: connect Stripe, then choose a deposit --}}
        <section id="payments" class="{{ $card }}">
            <div class="{{ $cardHead }} flex flex-wrap items-start justify-between gap-3">
                <div>
                    <flux:heading size="lg">Payments &amp; deposits</flux:heading>
                    <flux:text class="mt-1 text-sm">Ask clients for money upfront to cut no-shows. Deposits are refunded automatically if the client cancels in time, or if you cancel.</flux:text>
                </div>
                @if ($stripeEnabled)
                    <flux:badge :color="$connected ? 'green' : ($stripeStarted ? 'amber' : 'zinc')" :icon="$connected ? 'check-circle' : null">
                        {{ $connected ? 'Taking payments' : ($stripeStarted ? 'Setup not finished' : 'Not set up') }}
                    </flux:badge>
                @endif
            </div>

            @unless ($stripeEnabled)
                <div class="p-5">
                    <flux:callout variant="secondary" icon="information-circle" heading="Online payments aren't available yet">
                        <flux:callout.text>Deposits will be ready to switch on soon. Until then, clients book without paying upfront.</flux:callout.text>
                    </flux:callout>
                </div>
            @else
                <ol class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    <li class="flex gap-4 p-5">
                        <span @class(['flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                            'bg-green-600 text-white' => $connected, 'bg-violet-500 text-white' => ! $connected])>
                            @if ($connected) <flux:icon.check variant="micro" /> @else 1 @endif
                        </span>
                        <div class="min-w-0 flex-1 space-y-3">
                            <div>
                                <div class="font-medium">Connect Stripe</div>
                                <flux:text class="text-sm">Payments go to your own Stripe account, never through us.</flux:text>
                            </div>
                            <livewire:dashboard.payouts />
                        </div>
                    </li>

                    <li class="flex gap-4 p-5">
                        <span @class(['flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                            'bg-violet-500 text-white' => $connected, 'bg-zinc-200 text-zinc-500 dark:bg-zinc-700 dark:text-zinc-300' => ! $connected])>2</span>
                        <form wire:submit="saveDeposits" class="min-w-0 flex-1 space-y-4">
                            <div>
                                <div class="font-medium">Choose a deposit, or save a card</div>
                                <flux:text class="text-sm">
                                    {{ $connected ? 'Taken when a client books online, and taken off their bill on the day.' : 'You can pick this now. It starts once Stripe is connected; until then clients book without paying.' }}
                                </flux:text>
                            </div>

                            <flux:radio.group wire:model.live="deposit_type" variant="cards" class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-5">
                                @foreach (DepositType::cases() as $type)
                                    <flux:radio :value="$type->value" :label="$type->label()" />
                                @endforeach
                            </flux:radio.group>

                            @if ($deposit_type === 'fixed')
                                <flux:input wire:model="deposit_fixed" label="Deposit amount" inputmode="decimal" placeholder="5.00" class="max-w-40" />
                            @elseif ($deposit_type === 'percent')
                                <flux:input type="number" min="1" max="100" wire:model="deposit_percent" label="Percentage of service price" class="max-w-40" />
                            @elseif ($deposit_type === 'card')
                                <div class="space-y-3">
                                    <flux:text class="text-sm">
                                        Clients save a card when they book online. Nothing is taken. If they don't turn up, cancel late or arrive late,
                                        you can charge the fee below from the booking in your calendar. Nothing is ever charged automatically, and clients get an email receipt.
                                    </flux:text>
                                    @foreach (\App\Models\BookingFee::TYPES as $fee => $label)
                                        <div class="grid grid-cols-[minmax(0,1fr)_auto_7rem] items-start gap-2">
                                            <div class="pt-2 text-sm font-medium">
                                                {{ $label }}
                                                @if ($fee === 'late_cancel')
                                                    <span class="block text-xs font-normal text-zinc-500">Cancelled with less than {{ \App\Support\ShopSite::hoursPhrase((int) $shop->cancellation_notice_hours) }} notice</span>
                                                @endif
                                            </div>
                                            <flux:select wire:model="fees.{{ $fee }}.type" class="w-28" aria-label="{{ $label }}: amount or percentage">
                                                <flux:select.option value="fixed">Amount</flux:select.option>
                                                <flux:select.option value="percent">% of price</flux:select.option>
                                            </flux:select>
                                            <div>
                                                <flux:input wire:model="fees.{{ $fee }}.value" inputmode="decimal" placeholder="Off" aria-label="{{ $label }}" />
                                                <flux:error name="fees.{{ $fee }}.value" />
                                            </div>
                                        </div>
                                    @endforeach
                                    <flux:text class="text-xs">Leave a fee blank to switch it off. A fee is never more than the booking costs.</flux:text>
                                </div>
                            @endif

                            @if ($deposit_type !== 'none')
                                <flux:select wire:model="deposit_no_show_threshold" :label="$deposit_type === 'card' ? 'Who saves a card?' : 'Who pays a deposit?'" class="max-w-md"
                                    description="Asking only clients who've missed appointments keeps booking easy for everyone else. Missed appointments are the ones you mark as No-show.">
                                    @foreach ($this::DEPOSIT_WHO as $value => $label)
                                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            @endif

                            <flux:button type="submit" variant="primary">Save</flux:button>
                        </form>
                    </li>
                </ol>
            @endunless
        </section>

        {{-- Profile --}}
        <form id="details" wire:submit="saveProfile" class="{{ $card }}">
            <div class="{{ $cardHead }}">
                <flux:heading size="lg">Business details</flux:heading>
                <flux:text class="mt-1 text-sm">How clients find and contact you.</flux:text>
            </div>
            <div class="space-y-5 p-5">
                <div class="flex items-center gap-4">
                    @if ($logo?->isPreviewable())
                        <img src="{{ $logo->temporaryUrl() }}" class="size-16 rounded-lg object-cover" alt="" />
                    @elseif ($shop->logoUrl())
                        <img src="{{ $shop->logoUrl() }}" class="size-16 rounded-lg object-cover" alt="" />
                    @else
                        <div class="flex size-16 items-center justify-center rounded-lg bg-zinc-200 font-bold dark:bg-zinc-700">{{ $shop->initials() }}</div>
                    @endif
                    <flux:input type="file" wire:model="logo" label="Logo" accept="image/*" description="JPG, PNG or WebP, up to 2 MB." />
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:input wire:model="name" label="Business name" required />
                    <flux:select wire:model="business_type" label="Type">
                        @foreach ($this->businessTypes() as $value => $label)
                            <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:input wire:model.live.debounce.400ms="slug" label="Website address" :description="Shop::urlForSlug(Str::slug($slug) ?: 'your-shop')" />
                <flux:textarea wire:model="description" label="About" rows="3" placeholder="Tell clients what makes your shop great." />
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:input wire:model="phone" label="Phone" type="tel" />
                    <flux:input wire:model="email" label="Email for booking notifications" type="email" />
                    <flux:input wire:model="address_line1" label="Address line 1" />
                    <flux:input wire:model="address_line2" label="Address line 2" />
                    <flux:input wire:model="city" label="Town / city" />
                    <flux:input wire:model="postcode" label="Postcode" />
                    <flux:select wire:model="timezone" label="Time zone">
                        @foreach (['Europe/London', 'Europe/Dublin', 'Europe/Paris', 'Europe/Berlin', 'Europe/Madrid', 'America/New_York', 'America/Chicago', 'America/Los_Angeles', 'America/Toronto', 'Australia/Sydney'] as $tz)
                            <flux:select.option :value="$tz">{{ $tz }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="currency" label="Currency">
                        @foreach (['gbp' => 'GBP £', 'eur' => 'EUR €', 'usd' => 'USD $', 'aud' => 'AUD $', 'cad' => 'CAD $'] as $code => $label)
                            <flux:select.option :value="$code">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            </div>
            <div class="{{ $cardFoot }}">
                <flux:button type="submit" variant="primary">Save details</flux:button>
            </div>
        </form>

        {{-- Website --}}
        <form id="website" wire:submit="saveWebsite" class="{{ $card }}">
            <div class="{{ $cardHead }}">
                <flux:heading size="lg">Your website</flux:heading>
                <flux:text class="mt-1 text-sm">Shown in your site's footer and when your link is shared. To change the look, layout, photos and sections, open the <flux:link :href="route('dashboard.website')" wire:navigate>website builder</flux:link>.</flux:text>
            </div>
            <div class="space-y-5 p-5">
                <flux:input wire:model="tagline" label="Tagline" placeholder="e.g. Classic cuts and hot towel shaves since 2015" description="One line shown under your name at the top of your site." />
                <div class="grid gap-5 sm:grid-cols-3">
                    <flux:input wire:model="instagram_url" label="Instagram" placeholder="https://instagram.com/yourshop" />
                    <flux:input wire:model="facebook_url" label="Facebook" placeholder="https://facebook.com/yourshop" />
                    <flux:input wire:model="tiktok_url" label="TikTok" placeholder="https://tiktok.com/@yourshop" />
                </div>
            </div>
            <div class="{{ $cardFoot }}">
                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>

        {{-- Booking rules --}}
        {{-- A "Book online" button on the shop's Google listing: the link goes in their Google Business Profile. --}}
        @php($googleLink = $shop->bookingUrl(['ref' => 'gbp']))
        <section id="google" class="{{ $card }}">
            <div class="{{ $cardHead }}">
                <flux:heading size="lg">Get booked from Google</flux:heading>
                <flux:text class="mt-1 text-sm">Add a "Book online" button to your listing on Google Search and Maps. It's free and takes two minutes.</flux:text>
            </div>
            <div class="space-y-4 p-5">
                <div x-data="{ copied: false }" class="flex items-center gap-2">
                    <flux:input readonly :value="$googleLink" aria-label="Your booking link for Google" class="flex-1" />
                    <flux:button icon="clipboard" x-on:click="navigator.clipboard.writeText(@js($googleLink)); copied = true; setTimeout(() => copied = false, 2000)">
                        <span x-show="! copied">Copy</span><span x-show="copied" x-cloak>Copied</span>
                    </flux:button>
                </div>
                <ol class="list-decimal space-y-1.5 pl-5 text-sm text-zinc-600 dark:text-zinc-300">
                    <li>Open your <flux:link href="https://business.google.com/" target="_blank" rel="noopener">Google Business Profile</flux:link>, or search Google for your business name while signed in.</li>
                    <li>Choose <strong>Edit profile</strong>, then <strong>Booking</strong> (on some screens it's under <strong>Contact → Appointment links</strong>).</li>
                    <li>Paste the link above and save. Google can take a few days to show the button.</li>
                </ol>
                <flux:text class="text-sm">Visits from it show as <strong>Google listing</strong> in Insights, so you can see how many bookings it brings.</flux:text>
                @unless ($shop->is_published)
                    <flux:callout icon="information-circle" variant="warning" heading="Publish your website first, so the link works for clients." />
                @endunless
            </div>
        </section>

        <form id="rules" wire:submit="saveRules" class="{{ $card }}">
            <div class="{{ $cardHead }}">
                <flux:heading size="lg">Online booking rules</flux:heading>
                <flux:text class="mt-1 text-sm">When clients can book, and how much notice they need to give.</flux:text>
            </div>
            <div class="space-y-5 p-5">
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:select wire:model="slot_interval" label="Show a start time every">
                        @foreach (Shop::SLOT_INTERVALS as $m)
                            <flux:select.option :value="$m">{{ $m === 60 ? '1 hour' : $m.' minutes' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="min_notice_minutes" label="Minimum notice">
                        @foreach ([0 => 'None', 30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours', 720 => '12 hours', 1440 => '1 day', 2880 => '2 days'] as $m => $label)
                            <flux:select.option :value="$m">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="max_advance_days" label="Clients can book up to">
                        @foreach ([7, 14, 28, 30, 60, 90, 180, 365] as $d)
                            <flux:select.option :value="$d">{{ $d }} days ahead</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="cancellation_notice_hours" label="Free cancellation until">
                        @foreach ([0 => 'Any time', 2 => '2 hours before', 6 => '6 hours before', 12 => '12 hours before', 24 => '24 hours before', 48 => '48 hours before'] as $h => $label)
                            <flux:select.option :value="$h">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:switch wire:model="allow_staff_selection" :label="'Let clients choose their '.$shop->staffNoun()" />
                <flux:switch wire:model="require_login" label="Clients must log in to book"
                    description="They log in, or create a free account, before choosing a time. You always know who's booked, and they can see and cancel their bookings." />
                @php($photosHelp = 'Up to '.\App\Support\BookingPhotos::MAX.' photos, such as a style they would like. You see them with the booking in your calendar. Only your team can see them, and they are deleted '.\App\Support\BookingPhotos::KEEP_DAYS.' days after the appointment.')
                <flux:switch wire:model="booking_photos" label="Let clients add photos when they book" :description="$photosHelp" />

                <div class="space-y-3">
                    <div>
                        <flux:heading>Questions when booking</flux:heading>
                        <flux:text class="text-sm">Up to {{ $this::MAX_QUESTIONS }}, such as "Any allergies?" or "Have you had a patch test with us?". You see the answers with the booking.</flux:text>
                    </div>
                    @foreach ($questions as $i => $q)
                        <div class="space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="question-{{ $i }}">
                            <div class="flex items-start gap-2">
                                <flux:input wire:model="questions.{{ $i }}.question" placeholder="e.g. Any allergies we should know about?" maxlength="160" class="flex-1" :aria-label="'Question '.($i + 1)" />
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeQuestion({{ $i }})" aria-label="Remove question" />
                            </div>
                            <div class="flex flex-wrap gap-x-6 gap-y-2">
                                <flux:checkbox wire:model="questions.{{ $i }}.required" label="Must be answered" />
                                <flux:checkbox wire:model="questions.{{ $i }}.new_only" label="New clients only" />
                            </div>
                        </div>
                    @endforeach
                    <flux:error name="questions" />
                    @if (count($questions) < $this::MAX_QUESTIONS)
                        <flux:button size="sm" icon="plus" wire:click="addQuestion">Add a question</flux:button>
                    @endif
                </div>

                @if (\App\Support\TextMessages::availableTo($shop))
                    <flux:separator />

                    <flux:heading>Text reminders</flux:heading>
                    <flux:switch wire:model="sms_reminders" label="Text clients a reminder the day before"
                        :description="'As well as the reminder email. Clients can untick it when they book. Your plan includes '.\App\Support\TextMessages::allowance().' texts a month; you\'ve used '.\App\Support\TextMessages::usedThisMonth($shop).' this month. After that, reminders go by email only.'" />
                    @if (config('platform.sms_sender') === 'shop')
                        <flux:input wire:model="sms_sender" label="Texts come from" maxlength="11" class="max-w-60"
                            :placeholder="\App\Services\Sms::senderName($shop->name)"
                            description="The name clients see instead of a phone number: up to 11 letters and numbers. They can't reply to it." />
                    @endif
                @endif
            </div>
            <div class="{{ $cardFoot }}">
                <flux:button type="submit" variant="primary">Save rules</flux:button>
            </div>
        </form>

        {{-- Follow-ups --}}
        <form id="follow-ups" wire:submit="saveFollowUps" class="{{ $card }}">
            <div class="{{ $cardHead }}">
                <flux:heading size="lg">Client follow-ups</flux:heading>
                <flux:text class="mt-1 text-sm">Emails that bring clients back, sent for you automatically. Every one has a link to stop them.</flux:text>
            </div>
            <div class="space-y-6 p-5">
                <flux:switch wire:model="review_requests" label="Ask for a review after each visit"
                    description="A few hours after the appointment, clients get an email with five stars to tap. Reviews show on your website and in search, and you can reply." />

                <flux:select wire:model="rebook_reminder_weeks" label="“Time to book again” email" class="max-w-md"
                    description="Sent this long after a client's last visit, with a button to book the same service with the same person. Not sent if they've already booked.">
                    @foreach ($this::REBOOK_WEEKS as $weeks)
                        <flux:select.option :value="$weeks">{{ $weeks === 0 ? 'Off' : $weeks.' weeks after their visit' }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:switch wire:model="waitlist_enabled" label="Waitlist for fully booked days"
                    description="When a day is full, clients can join its waitlist. If someone cancels or moves, the people waiting get an email straight away." />

                <div class="space-y-3">
                    <flux:switch wire:model.live="birthday_messages" label="Birthday message"
                        description="On a client's birthday, if you've added it on their page, they get a short happy-birthday email from you." />
                    @if ($birthday_messages)
                        <flux:input wire:model="birthday_offer" label="Birthday treat (optional)" maxlength="160" placeholder="e.g. 20% off any service this month, just mention it when you book" />
                    @endif
                </div>

                <flux:switch wire:model="tips_enabled" label="Let clients tip online"
                    :description="$shop->canTakePayments() ? 'After their visit, the booking page and review email offer a tip by card. It all goes to you; there is no fee from us.' : 'Connect Stripe under Payments first. Then, after their visit, clients can tip by card.'" />
            </div>
            <div class="{{ $cardFoot }}">
                <flux:button type="submit" variant="primary">Save follow-ups</flux:button>
            </div>
        </form>

    </div>
</div>
