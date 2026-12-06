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
    public bool $sms_reminders = true;
    public string $sms_sender = '';

    // Deposits
    public string $deposit_type = 'none';
    public string $deposit_fixed = '';
    public int $deposit_percent = 20;

    public bool $is_published = false;

    #[Computed]
    public function shop(): Shop
    {
        return CurrentShop::getOrFail();
    }

    public function mount(): void
    {
        $shop = $this->shop;

        foreach (['name', 'slug', 'business_type', 'timezone', 'currency', 'slot_interval', 'min_notice_minutes', 'max_advance_days', 'cancellation_notice_hours', 'allow_staff_selection', 'require_login', 'is_published', 'sms_reminders'] as $field) {
            $this->{$field} = $shop->{$field};
        }
        foreach (['description', 'phone', 'email', 'address_line1', 'address_line2', 'city', 'postcode', 'tagline', 'instagram_url', 'facebook_url', 'tiktok_url', 'sms_sender'] as $field) {
            $this->{$field} = (string) $shop->{$field};
        }

        $this->deposit_type = $shop->deposit_type->value;
        if ($shop->deposit_type === DepositType::Fixed) {
            $this->deposit_fixed = Money::toMajor($shop->deposit_value);
        }
        if ($shop->deposit_type === DepositType::Percent) {
            $this->deposit_percent = $shop->deposit_value;
        }
    }

    public function saveProfile(): void
    {
        $shop = $this->shop;
        $this->slug = Str::slug($this->slug);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => Shop::slugRules($shop->id),
            'business_type' => ['required', Rule::in(array_keys(Shop::BUSINESS_TYPES))],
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
            'deposit_type' => ['required', Rule::enum(DepositType::class)],
            'deposit_fixed' => ['required_if:deposit_type,fixed', 'nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'deposit_percent' => ['required_if:deposit_type,percent', 'integer', 'min:1', 'max:100'],
            'sms_reminders' => ['boolean'],
            'sms_sender' => ['nullable', 'string', 'max:11', 'regex:/^(?=.*[A-Za-z])[A-Za-z0-9 ]+$/'],
        ], ['sms_sender.regex' => 'Use letters, numbers and spaces only, with at least one letter.']);

        $type = DepositType::from($this->deposit_type);

        $this->shop->update([
            'slot_interval' => $this->slot_interval,
            'min_notice_minutes' => $this->min_notice_minutes,
            'max_advance_days' => $this->max_advance_days,
            'cancellation_notice_hours' => $this->cancellation_notice_hours,
            'allow_staff_selection' => $this->allow_staff_selection,
            'require_login' => $this->require_login,
            'sms_reminders' => $this->sms_reminders,
            'sms_sender' => trim($this->sms_sender) ?: null,
            'deposit_type' => $type,
            'deposit_value' => match ($type) {
                DepositType::Fixed => Money::toMinor($this->deposit_fixed),
                DepositType::Percent => $this->deposit_percent,
                default => 0,
            },
        ]);

        Flux::toast(variant: 'success', text: 'Booking rules saved.');
    }

    public function togglePublished(): void
    {
        $this->is_published = ! $this->is_published;
        $this->shop->update(['is_published' => $this->is_published]);

        Flux::toast(variant: 'success', text: $this->is_published ? 'Your website is live!' : 'Website hidden.');
    }

    public function with(): array
    {
        return [
            'stripeEnabled' => app(StripeService::class)->enabled(),
        ];
    }
}; ?>

<div class="max-w-3xl space-y-12">
    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
    @endif
    @if (session('error'))
        <flux:callout variant="danger" icon="x-circle" :heading="session('error')" />
    @endif

    {{-- Publish --}}
    <section class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <div>
            <flux:heading size="lg">Website {!! $is_published ? '<span class="text-green-600">is live</span>' : '<span class="text-zinc-500">is hidden</span>' !!}</flux:heading>
            <flux:link :href="$this->shop->bookingUrl()" target="_blank" class="text-sm">{{ $this->shop->bookingUrl() }}</flux:link>
        </div>
        <flux:button :variant="$is_published ? 'ghost' : 'primary'" wire:click="togglePublished">{{ $is_published ? 'Unpublish' : 'Publish website' }}</flux:button>
    </section>

    {{-- Profile --}}
    <form wire:submit="saveProfile" class="space-y-5">
        <flux:heading size="lg">Business details</flux:heading>

        <div class="flex items-center gap-4">
            @if ($logo?->isPreviewable())
                <img src="{{ $logo->temporaryUrl() }}" class="size-16 rounded-lg object-cover" alt="" />
            @elseif ($this->shop->logoUrl())
                <img src="{{ $this->shop->logoUrl() }}" class="size-16 rounded-lg object-cover" alt="" />
            @else
                <div class="flex size-16 items-center justify-center rounded-lg bg-zinc-200 font-bold dark:bg-zinc-700">{{ $this->shop->initials() }}</div>
            @endif
            <flux:input type="file" wire:model="logo" label="Logo" accept="image/*" description="JPG, PNG or WebP, up to 2 MB." />
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:input wire:model="name" label="Business name" required />
            <flux:select wire:model="business_type" label="Type">
                @foreach (Shop::BUSINESS_TYPES as $value => $label)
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
        <flux:button type="submit" variant="primary">Save details</flux:button>
    </form>

    {{-- Website --}}
    <form wire:submit="saveWebsite" class="space-y-5">
        <div>
            <flux:heading size="lg">Your website</flux:heading>
            <flux:text class="mt-1">Shown in your site's footer and when your link is shared. To change the look, layout, photos and sections, open the <flux:link :href="route('dashboard.website')" wire:navigate>website builder</flux:link>.</flux:text>
        </div>

        <flux:input wire:model="tagline" label="Tagline" placeholder="e.g. Classic cuts and hot towel shaves since 2015" description="One line shown under your name at the top of your site." />

        <div class="grid gap-5 sm:grid-cols-3">
            <flux:input wire:model="instagram_url" label="Instagram" placeholder="https://instagram.com/yourshop" />
            <flux:input wire:model="facebook_url" label="Facebook" placeholder="https://facebook.com/yourshop" />
            <flux:input wire:model="tiktok_url" label="TikTok" placeholder="https://tiktok.com/@yourshop" />
        </div>

        <flux:button type="submit" variant="primary">Save</flux:button>
    </form>

    {{-- Booking rules --}}
    <form wire:submit="saveRules" class="space-y-5">
        <flux:heading size="lg">Online booking rules</flux:heading>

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
        <flux:switch wire:model="allow_staff_selection" :label="'Let clients choose their '.$this->shop->staffNoun()" />
        <flux:switch wire:model="require_login" label="Clients must log in to book"
            description="They log in, or create a free account, before choosing a time. You always know who's booked, and they can see and cancel their bookings." />

        @if (\App\Support\TextMessages::availableTo($this->shop))
            <flux:separator />

            <flux:heading>Text reminders</flux:heading>
            <flux:switch wire:model="sms_reminders" label="Text clients a reminder the day before"
                :description="'As well as the reminder email. Clients can untick it when they book. Your plan includes '.\App\Support\TextMessages::allowance().' texts a month; you\'ve used '.\App\Support\TextMessages::usedThisMonth($this->shop).' this month. After that, reminders go by email only.'" />
            @if (config('platform.sms_sender') === 'shop')
                <flux:input wire:model="sms_sender" label="Texts come from" maxlength="11" class="max-w-60"
                    :placeholder="\App\Services\Sms::senderName($this->shop->name)"
                    description="The name clients see instead of a phone number: up to 11 letters and numbers. They can't reply to it." />
            @endif
        @endif

        <flux:separator />

        <flux:heading>Deposits</flux:heading>
        <flux:text>Ask for money upfront to reduce no-shows. Deposits are refunded automatically if the client cancels in time or you cancel.</flux:text>

        @unless ($stripeEnabled)
            <flux:callout variant="warning" icon="exclamation-triangle" heading="Online payments are not configured on this platform yet (STRIPE_SECRET is missing). Deposits are skipped until it is." />
        @else
            @if ($deposit_type !== 'none' && ! $this->shop->canTakePayments())
                <flux:callout variant="warning" icon="exclamation-triangle" heading="Connect Stripe to start taking deposits">
                    <flux:callout.text>Deposits are paid straight into your own Stripe account. Until you connect it (Payouts, below), clients book without paying a deposit.</flux:callout.text>
                </flux:callout>
            @endif
        @endunless

        <flux:radio.group wire:model.live="deposit_type" variant="cards" class="grid grid-cols-2 sm:grid-cols-4">
            @foreach (DepositType::cases() as $type)
                <flux:radio :value="$type->value" :label="$type->label()" />
            @endforeach
        </flux:radio.group>

        @if ($deposit_type === 'fixed')
            <flux:input wire:model="deposit_fixed" label="Deposit amount" inputmode="decimal" placeholder="5.00" class="max-w-40" />
        @elseif ($deposit_type === 'percent')
            <flux:input type="number" min="1" max="100" wire:model="deposit_percent" label="Percentage of service price" class="max-w-40" />
        @endif

        <flux:button type="submit" variant="primary">Save rules</flux:button>
    </form>

    {{-- Stripe Connect --}}
    @if ($stripeEnabled)
        <livewire:dashboard.payouts />
    @endif
</div>
