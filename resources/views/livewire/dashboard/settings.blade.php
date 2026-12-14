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

/*
 * Shop settings, in four tabs: Business, Booking, Payments and Client messages.
 * Switches and drop-downs save as soon as they change (see updated()); only
 * typed-in things (details, questions, deposits, a few one-line fields) have a
 * Save button. The website's own words, links and going live are in the builder.
 */
new #[Title('Settings')] class extends Component {
    use WithFileUploads;

    public const TABS = [
        'business' => ['Business', 'building-storefront'],
        'booking' => ['Booking', 'calendar-days'],
        'payments' => ['Payments', 'banknotes'],
        'messages' => ['Client messages', 'envelope'],
    ];

    /** Old links went to a section of one long page (#payments, #rules…): the tab each now lives on. */
    public const SECTION_TABS = [
        'details' => 'business', 'rules' => 'booking', 'questions' => 'booking',
        'payments' => 'payments', 'tips' => 'payments', 'follow-ups' => 'messages', 'reminders' => 'messages',
    ];

    public string $tab = 'business';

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

    #[Computed]
    public function shop(): Shop
    {
        return CurrentShop::getOrFail();
    }

    public function mount(): void
    {
        $shop = $this->shop;

        $tab = (string) request()->query('tab');
        $this->tab = isset(self::TABS[$tab]) ? $tab : 'business';

        foreach (['name', 'slug', 'business_type', 'timezone', 'currency', 'slot_interval', 'min_notice_minutes', 'max_advance_days', 'cancellation_notice_hours', 'allow_staff_selection', 'require_login', 'booking_photos', 'sms_reminders', 'deposit_no_show_threshold', 'review_requests', 'rebook_reminder_weeks', 'waitlist_enabled', 'tips_enabled', 'birthday_messages'] as $field) {
            $this->{$field} = $shop->{$field};
        }
        foreach (['description', 'phone', 'email', 'address_line1', 'address_line2', 'city', 'postcode', 'sms_sender', 'birthday_offer'] as $field) {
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

    /** Settings that save the moment they change, with the rule each must pass. */
    protected function instantRules(): array
    {
        return [
            'slot_interval' => ['required', 'integer', Rule::in(Shop::SLOT_INTERVALS)],
            'min_notice_minutes' => ['required', 'integer', 'min:0', 'max:20160'],
            'max_advance_days' => ['required', 'integer', 'min:1', 'max:365'],
            'cancellation_notice_hours' => ['required', 'integer', 'min:0', 'max:336'],
            'allow_staff_selection' => ['boolean'],
            'require_login' => ['boolean'],
            'booking_photos' => ['boolean'],
            'sms_reminders' => ['boolean'],
            'review_requests' => ['boolean'],
            'rebook_reminder_weeks' => ['required', 'integer', Rule::in(self::REBOOK_WEEKS)],
            'waitlist_enabled' => ['boolean'],
            'tips_enabled' => ['boolean'],
            'birthday_messages' => ['boolean'],
        ];
    }

    public function updated(string $property): void
    {
        $rules = $this->instantRules()[$property] ?? null;
        if ($rules === null) {
            return;
        }

        $this->validateOnly($property, [$property => $rules]);
        $this->shop->update([$property => $this->{$property}]);
        Flux::toast(variant: 'success', text: 'Saved.', duration: 1500);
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

    /** Booking rules and questions (the switches and drop-downs also save on their own). */
    public function saveRules(): void
    {
        $this->validate([
            ...collect($this->instantRules())->only(['slot_interval', 'min_notice_minutes', 'max_advance_days', 'cancellation_notice_hours', 'allow_staff_selection', 'require_login', 'booking_photos', 'sms_reminders'])->all(),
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

        Flux::toast(variant: 'success', text: 'Saved.');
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

    /** Client messages: the switches save on their own; this saves the birthday treat and text sender too. */
    public function saveFollowUps(): void
    {
        $this->validate([
            ...collect($this->instantRules())->only(['review_requests', 'rebook_reminder_weeks', 'waitlist_enabled', 'tips_enabled', 'birthday_messages', 'sms_reminders'])->all(),
            'birthday_offer' => ['nullable', 'string', 'max:160'],
            'sms_sender' => ['nullable', 'string', 'max:11', 'regex:/^(?=.*[A-Za-z])[A-Za-z0-9 ]+$/'],
        ], ['sms_sender.regex' => 'Use letters, numbers and spaces only, with at least one letter.']);

        $this->shop->update([
            'tips_enabled' => $this->tips_enabled,
            'birthday_messages' => $this->birthday_messages,
            'birthday_offer' => trim($this->birthday_offer) ?: null,
            'review_requests' => $this->review_requests,
            'rebook_reminder_weeks' => $this->rebook_reminder_weeks,
            'waitlist_enabled' => $this->waitlist_enabled,
            'sms_reminders' => $this->sms_reminders,
            'sms_sender' => trim($this->sms_sender) ?: null,
        ]);

        Flux::toast(variant: 'success', text: 'Saved.');
    }

    /** The Stripe box connected (or lost) the account in another tab: re-read the shop. */
    #[On('stripe-status-changed')]
    public function stripeChanged(): void
    {
        unset($this->shop);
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
    $feesSet = collect($fees)->contains(fn ($f) => $f['value'] !== '');
    $card = 'scroll-mt-6 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900';
    $cardHead = 'border-b border-zinc-200 px-5 py-4 dark:border-zinc-700';
    $cardFoot = 'flex justify-end border-t border-zinc-200 bg-zinc-50 px-5 py-3 dark:border-zinc-700 dark:bg-zinc-800/50';
@endphp

{{--
    Tabs switch in the browser (no reload). ?tab=payments opens one directly, and old
    links to a section (#payments, #rules, #follow-ups…) open the tab it's now on.
--}}
<div class="max-w-3xl space-y-6"
    x-data="{
        tab: @js($tab),
        sections: @js($this::SECTION_TABS),
        // The server is told too (without a request), so a re-render keeps this tab showing.
        show(tab) {
            this.tab = tab;
            this.$wire.tab = tab;
        },
        go(tab) {
            this.show(tab);
            const url = new URL(window.location);
            url.searchParams.set('tab', tab);
            url.hash = '';
            history.replaceState(history.state, '', url);
        },
        fromHash() {
            const id = window.location.hash.slice(1);
            if (this.sections[id]) {
                this.show(this.sections[id]);
                this.$nextTick(() => document.getElementById(id)?.scrollIntoView({ block: 'start' }));
            }
        },
    }"
    x-init="fromHash()" x-on:hashchange.window="fromHash()">

    <flux:heading size="xl">Settings</flux:heading>

    {{-- Deposits are switched on but can't be taken yet: say so at the top, where it's seen. --}}
    @if ($stripeEnabled && $depositsOn && ! $connected)
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Connect Stripe to start taking deposits">
            <flux:callout.text>You've asked for deposits, but clients are booking without paying one until Stripe is connected.</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" variant="primary" x-on:click="go('payments')">{{ $stripeStarted ? 'Finish Stripe setup' : 'Connect Stripe' }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <div class="-mx-1 flex gap-1 overflow-x-auto border-b border-zinc-200 px-1 dark:border-zinc-700" role="tablist" aria-label="Settings">
        @foreach ($this::TABS as $key => [$label, $icon])
            <button type="button" role="tab" x-on:click="go(@js($key))" :aria-selected="tab === @js($key)"
                @class(['-mb-px flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium transition',
                    'border-violet-600 text-zinc-900 dark:text-white' => $tab === $key,
                    'border-transparent text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' => $tab !== $key])
                :class="{ 'border-violet-600 text-zinc-900 dark:text-white': tab === @js($key), 'border-transparent text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200': tab !== @js($key) }">
                <flux:icon :icon="$icon" variant="mini" class="opacity-70" />
                {{ $label }}
                @if ($key === 'payments' && $stripeEnabled && ! $connected)
                    <span class="size-2 rounded-full bg-amber-500" title="Stripe isn't connected"></span>
                @endif
            </button>
        @endforeach
    </div>

    {{-- ------------------------------------------------------------ Business --}}
    <div x-show="tab === 'business'" @if ($tab !== 'business') style="display: none" @endif class="space-y-6">
        <form id="details" wire:submit="saveProfile" class="{{ $card }}">
            <div class="{{ $cardHead }}">
                <flux:heading size="lg">Business details</flux:heading>
                <flux:text class="mt-1 text-sm">How clients find and contact you. Your tagline, social links and whether your site is live are in the <flux:link :href="route('dashboard.website')" wire:navigate>website builder</flux:link>.</flux:text>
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
    </div>

    {{-- ------------------------------------------------------------ Booking --}}
    <div x-show="tab === 'booking'" @if ($tab !== 'booking') style="display: none" @endif class="space-y-6">
        <section id="rules" class="{{ $card }}">
            <div class="{{ $cardHead }}">
                <flux:heading size="lg">Online booking</flux:heading>
                <flux:text class="mt-1 text-sm">When clients can book, and how much notice they need to give. Changes save straight away.</flux:text>
            </div>
            <div class="space-y-5 p-5">
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:select wire:model.live="slot_interval" label="Show a start time every">
                        @foreach (Shop::SLOT_INTERVALS as $m)
                            <flux:select.option :value="$m">{{ $m === 60 ? '1 hour' : $m.' minutes' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model.live="min_notice_minutes" label="Minimum notice">
                        @foreach ([0 => 'None', 30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours', 720 => '12 hours', 1440 => '1 day', 2880 => '2 days'] as $m => $label)
                            <flux:select.option :value="$m">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model.live="max_advance_days" label="Clients can book up to">
                        @foreach ([7, 14, 28, 30, 60, 90, 180, 365] as $d)
                            <flux:select.option :value="$d">{{ $d }} days ahead</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model.live="cancellation_notice_hours" label="Free cancellation until">
                        @foreach ([0 => 'Any time', 2 => '2 hours before', 6 => '6 hours before', 12 => '12 hours before', 24 => '24 hours before', 48 => '48 hours before'] as $h => $label)
                            <flux:select.option :value="$h">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:switch wire:model.live="allow_staff_selection" :label="'Let clients choose their '.$shop->staffNoun()" />
                <flux:switch wire:model.live="require_login" label="Clients must log in to book"
                    description="They log in, or create a free account, before choosing a time. You always know who's booked, and they can see and cancel their bookings." />
                @php($photosHelp = 'Up to '.\App\Support\BookingPhotos::MAX.' photos, such as a style they would like. You see them with the booking in your calendar. Only your team can see them, and they are deleted '.\App\Support\BookingPhotos::KEEP_DAYS.' days after the appointment.')
                <flux:switch wire:model.live="booking_photos" label="Let clients add photos when they book" :description="$photosHelp" />
            </div>
        </section>

        <form id="questions" wire:submit="saveRules" class="{{ $card }}">
            <div class="{{ $cardHead }}">
                <flux:heading size="lg">Questions when booking</flux:heading>
                <flux:text class="mt-1 text-sm">Optional. Up to {{ $this::MAX_QUESTIONS }}, such as "Any allergies?" or "Have you had a patch test with us?". You see the answers with the booking.</flux:text>
            </div>
            <div class="space-y-3 p-5">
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
                <div class="flex items-center justify-between gap-3">
                    @if (count($questions) < $this::MAX_QUESTIONS)
                        <flux:button size="sm" icon="plus" wire:click="addQuestion">Add a question</flux:button>
                    @else
                        <span></span>
                    @endif
                    @if ($questions || $shop->booking_questions)
                        <flux:button type="submit" size="sm" variant="primary">Save questions</flux:button>
                    @endif
                </div>
            </div>
        </form>
    </div>

    {{-- ------------------------------------------------------------ Payments --}}
    <div x-show="tab === 'payments'" @if ($tab !== 'payments') style="display: none" @endif class="space-y-6">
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
                                <flux:text class="text-sm">
                                    Clients save a card when they book online. Nothing is taken unless you charge a fee from the booking in your calendar, and clients get an email receipt.
                                </flux:text>
                                {{-- Fees are optional: tucked away until wanted, open when some are set. --}}
                                <details wire:ignore.self class="group rounded-lg border border-zinc-200 dark:border-zinc-700" @if ($feesSet || $errors->has('fees.*')) open @endif>
                                    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-4 py-3 text-sm font-medium">
                                        {{ $feesSet ? 'Card fees' : 'Add card fees (optional)' }}
                                        <flux:icon.chevron-down variant="mini" class="text-zinc-400 transition group-open:rotate-180" />
                                    </summary>
                                    <div class="space-y-3 border-t border-zinc-200 p-4 dark:border-zinc-700">
                                        <flux:text class="text-sm">If a client doesn't turn up, cancels late or arrives late, you can charge the fee from the booking. Nothing is ever charged automatically.</flux:text>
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
                                </details>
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

        <section id="tips" class="{{ $card }} p-5">
            <flux:switch wire:model.live="tips_enabled" label="Let clients tip online"
                :description="$shop->canTakePayments() ? 'After their visit, the booking page and review email offer a tip by card. It all goes to you; there is no fee from us.' : 'Connect Stripe above first. Then, after their visit, clients can tip by card.'" />
        </section>
    </div>

    {{-- ------------------------------------------------------------ Client messages --}}
    <div x-show="tab === 'messages'" @if ($tab !== 'messages') style="display: none" @endif class="space-y-6">
        <section id="follow-ups" class="{{ $card }}">
            <div class="{{ $cardHead }}">
                <flux:heading size="lg">Client messages</flux:heading>
                <flux:text class="mt-1 text-sm">Sent for you automatically. Every one has a link to stop them. Changes save straight away.</flux:text>
            </div>
            <div class="space-y-6 p-5">
                @if (\App\Support\TextMessages::availableTo($shop))
                    <div id="reminders" class="space-y-3">
                        <flux:switch wire:model.live="sms_reminders" label="Text clients a reminder the day before"
                            :description="'As well as the reminder email. Clients can untick it when they book. Your plan includes '.\App\Support\TextMessages::allowance().' texts a month; you\'ve used '.\App\Support\TextMessages::usedThisMonth($shop).' this month. After that, reminders go by email only.'" />
                        @if ($sms_reminders && config('platform.sms_sender') === 'shop')
                            <form wire:submit="saveFollowUps" class="flex items-end gap-2">
                                <flux:input wire:model="sms_sender" label="Texts come from" maxlength="11" class="max-w-60"
                                    :placeholder="\App\Services\Sms::senderName($shop->name)"
                                    description="The name clients see instead of a phone number: up to 11 letters and numbers. They can't reply to it." />
                                <flux:button type="submit" size="sm" class="mb-7">Save</flux:button>
                            </form>
                        @endif
                    </div>
                @endif

                <flux:switch wire:model.live="review_requests" label="Ask for a review after each visit"
                    description="A few hours after the appointment, clients get an email with five stars to tap. Reviews show on your website and in search, and you can reply." />

                <flux:select wire:model.live="rebook_reminder_weeks" label="“Time to book again” email" class="max-w-md"
                    description="Sent this long after a client's last visit, with a button to book the same service with the same person. Not sent if they've already booked.">
                    @foreach ($this::REBOOK_WEEKS as $weeks)
                        <flux:select.option :value="$weeks">{{ $weeks === 0 ? 'Off' : $weeks.' weeks after their visit' }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:switch wire:model.live="waitlist_enabled" label="Waitlist for fully booked days"
                    description="When a day is full, clients can join its waitlist. If someone cancels or moves, the people waiting get an email straight away." />

                <div class="space-y-3">
                    <flux:switch wire:model.live="birthday_messages" label="Birthday message"
                        description="On a client's birthday, if you've added it on their page, they get a short happy-birthday email from you." />
                    @if ($birthday_messages)
                        <form wire:submit="saveFollowUps" class="flex items-end gap-2">
                            <flux:input wire:model="birthday_offer" label="Birthday treat (optional)" maxlength="160" class="flex-1" placeholder="e.g. 20% off any service this month, just mention it when you book" />
                            <flux:button type="submit" size="sm">Save</flux:button>
                        </form>
                    @endif
                </div>
            </div>
        </section>
    </div>
</div>
