<?php

use App\Models\Shop;
use App\Models\WorkingHour;
use App\Support\CurrentShop;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Set up your business')] class extends Component {
    public string $name = '';
    public string $business_type = 'barber';
    public string $phone = '';
    public string $address_line1 = '';
    public string $city = '';
    public string $postcode = '';
    public bool $i_work_here = true;

    /** Admins only: a demo shop (see Shop::scopeListed). */
    public bool $demo = false;

    /** Admins only: set it up for someone else (an existing account, or a new one made here). Blank: the admin. */
    public string $owner_email = '';
    public string $owner_name = '';
    public bool $owner_welcome = true;
    public string $template = 'barber';

    /** The invite code from the link they came in on (see the 'referral' route). */
    #[Locked]
    public ?string $referralCode = null;

    /** The campaign page they came from in the last month (see CampaignController). */
    #[Locked]
    public ?int $campaignPageId = null;

    public function mount(): void
    {
        $this->referralCode = request()->cookie(\App\Models\Referral::COOKIE);
        $this->campaignPageId = (int) request()->cookie(\App\Models\CampaignPage::COOKIE) ?: null;

        // Start on the first type on offer if admins have removed the usual one.
        $types = \App\Models\BusinessType::names();
        if (! isset($types[$this->business_type])) {
            $this->business_type = (string) array_key_first($types);
        }
        $this->template = $this->templateFor($this->business_type);
    }

    /** The business that invited them: never one of their own. */
    #[Computed]
    public function invitedBy(): ?Shop
    {
        if (! $this->referralCode || ! app(\App\Services\BillingService::class)->referralsEnabled()) {
            return null;
        }

        return Shop::where('referral_code', $this->referralCode)->where('owner_id', '!=', Auth::id())->first();
    }

    /** Starter menus so a new shop can take bookings in minutes. */
    private const TEMPLATES = [
        'barber' => [
            'Haircuts' => [['Haircut', 30, 1800], ['Skin fade', 45, 2200], ['Buzz cut', 20, 1200], ['Kids cut (under 12)', 30, 1400]],
            'Beard' => [['Beard trim', 20, 1200], ['Hot towel shave', 30, 2000], ['Haircut & beard trim', 50, 2800]],
        ],
        'hair_salon' => [
            'Cut & style' => [['Ladies cut & blow dry', 60, 4500], ['Blow dry', 45, 3000], ['Gents cut', 30, 2200]],
            'Colour' => [['Root tint', 90, 5500], ['Full head highlights', 150, 9500], ['Toner', 30, 2500]],
        ],
        'nail_salon' => [
            'Manicures' => [['Classic manicure', 30, 2000], ['Gel manicure', 45, 2800], ['Gel removal', 20, 1000]],
            'Pedicures' => [['Classic pedicure', 45, 2800], ['Gel pedicure', 60, 3500]],
            'Extensions & art' => [['Acrylic full set', 75, 3800], ['Acrylic infills', 60, 3000], ['BIAB overlay', 60, 3500], ['Nail art (per nail)', 10, 300]],
        ],
        'beauty' => [
            'Brows & lashes' => [['Brow shape & tint', 30, 1800], ['Lash lift & tint', 60, 4000], ['Brow lamination', 45, 3500]],
            'Skin & waxing' => [['Express facial', 30, 3000], ['Signature facial', 60, 5500], ['Half leg wax', 30, 2200]],
        ],
        'fitness' => [
            'Personal training' => [['Free consultation', 30, 0], ['1:1 session', 60, 4000], ['Express session', 30, 2500]],
            'Packages & groups' => [['Partner session (2 people)', 60, 5500], ['Small group session', 60, 1500], ['Fitness assessment', 45, 3500]],
        ],
        'none' => [],
    ];

    /** How each starter menu is offered: [label, icon]. */
    private const TEMPLATE_INFO = [
        'barber' => ['Barbershop', 'scissors'],
        'hair_salon' => ['Hair salon', 'sparkles'],
        'nail_salon' => ['Nail salon', 'hand-raised'],
        'beauty' => ['Beauty', 'face-smile'],
        'fitness' => ['Personal training', 'bolt'],
        'none' => ['Start empty', 'plus'],
    ];

    /**
     * The starter menu that suits a type of business, including types admins add later
     * (matched on the words in its key, e.g. personal_trainer → fitness).
     */
    private function templateFor(string $type): string
    {
        $matches = [
            'barber' => ['barber'],
            'nail_salon' => ['nail'],
            'fitness' => ['train', 'fitness', 'gym', 'coach', 'pilates', 'yoga', 'sport'],
            'beauty' => ['beauty', 'lash', 'brow', 'spa', 'aesthetic', 'skin', 'wax', 'tan'],
            'hair_salon' => ['hair', 'unisex', 'salon'],
        ];

        foreach ($matches as $template => $words) {
            foreach ($words as $word) {
                if (str_contains($type, $word)) {
                    return $template;
                }
            }
        }

        return 'none';
    }

    /** Suggest the matching starter menu when they pick their type of business. */
    public function updatedBusinessType(string $type): void
    {
        $this->template = $this->templateFor($type);
    }

    /** What a team member is called in the business they've picked ("trainer"). */
    #[Computed]
    public function staffNoun(): string
    {
        return \App\Models\BusinessType::forKey($this->business_type)?->staff_noun ?: 'team member';
    }

    /** The starter menus, with what's in each, for the picker. */
    #[Computed]
    public function templates(): array
    {
        return collect(self::TEMPLATE_INFO)->map(fn ($info, $key) => [
            'label' => $info[0],
            'icon' => $info[1],
            'services' => collect(self::TEMPLATES[$key])->flatten(1)->pluck(0)->all(),
        ])->all();
    }

    /** Owner admins can pause new businesses signing up (admin → Settings). Admins can still create shops. */
    public function closed(): bool
    {
        return ! config('platform.signups_open') && ! Auth::user()?->is_admin;
    }

    public function create(): void
    {
        abort_if($this->closed(), 403, "We're not taking new businesses right now.");

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'business_type' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Models\BusinessType::names()))],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'template' => ['required', 'in:'.implode(',', array_keys(self::TEMPLATES))],
        ]);

        $admin = Auth::user()->is_admin ? Auth::user() : null;
        $ownerEmail = \Illuminate\Support\Str::lower(trim($this->owner_email));
        $forSomeoneElse = $admin && $ownerEmail !== '' && $ownerEmail !== $admin->email;
        $existingOwner = null;

        if ($forSomeoneElse) {
            $this->validate(['owner_email' => ['email', 'max:255']], [], ['owner_email' => "owner's email"]);
            $existingOwner = \App\Models\User::where('email', $ownerEmail)->first();
            if (! $existingOwner) {
                $this->validate(['owner_name' => ['required', 'string', 'max:255']], ['owner_name.required' => "There's no account with that email yet. Add their name to make one."]);
            }
        }

        $shop = DB::transaction(function () use ($validated, $forSomeoneElse, $existingOwner, $ownerEmail) {
            $user = ! $forSomeoneElse ? Auth::user()
                : ($existingOwner ?? \App\Support\AdminAccounts::create($this->owner_name, $ownerEmail, welcome: false));

            $shop = new Shop(collect($validated)->except('template')->all());
            $shop->slug = Shop::uniqueSlug($validated['name']);
            $shop->email = $user->email;
            $shop->owner_id = $user->id;
            if ($this->demo && Auth::user()->is_admin) {
                $shop->forceFill(['is_demo' => true, 'billing_exempt' => true]);
            }
            $shop->save();

            if (! $shop->is_demo && ! $forSomeoneElse && $this->campaignPageId && \App\Models\CampaignPage::whereKey($this->campaignPageId)->exists()) {
                $shop->forceFill(['campaign_page_id' => $this->campaignPageId])->save();
            }

            if (! $shop->is_demo && ! $forSomeoneElse && $inviter = $this->invitedBy) {
                \App\Models\Referral::create(['referrer_shop_id' => $inviter->id, 'referred_shop_id' => $shop->id]);
            }

            // Default opening hours: Tue–Sat 9–5:30 (most barbers close Sun/Mon); edit in Opening hours.
            foreach ([1, 2, 3, 4, 5, 6] as $dow) {
                WorkingHour::create(['shop_id' => $shop->id, 'day_of_week' => $dow, 'starts_at' => '09:00', 'ends_at' => $dow === 6 ? '16:00' : '17:30']);
            }

            $staff = collect();
            if ($this->i_work_here) {
                $staff->push($shop->staff()->create([
                    'name' => $user->name,
                    'email' => $user->email,
                    'user_id' => $user->id,
                    'role' => 'manager',
                    'title' => ucfirst($shop->staffNoun()),
                ]));
            }

            $sort = 0;
            foreach (self::TEMPLATES[$validated['template']] as $categoryName => $services) {
                $category = $shop->serviceCategories()->create(['name' => $categoryName, 'sort_order' => $sort++]);
                foreach ($services as $i => [$svcName, $duration, $price]) {
                    $service = $shop->services()->create([
                        'service_category_id' => $category->id,
                        'name' => $svcName,
                        'duration_minutes' => $duration,
                        'price' => $price,
                        'sort_order' => $i,
                    ]);
                    $service->staff()->sync($staff->pluck('id'));
                }
            }

            return $shop;
        });

        // A new owner gets a link to choose their password.
        if ($forSomeoneElse && ! $existingOwner && $this->owner_welcome) {
            \App\Support\AdminAccounts::sendWelcome($shop->owner, $shop->name);
        }

        if ($forSomeoneElse) {
            if ($shop->is_demo && app(\App\Services\DemoData::class)->canFill($shop)) {
                app(\App\Services\DemoData::class)->fill($shop);
            }
            session()->flash('status', "{$shop->name} is set up for {$shop->owner->name}."
                .(! $existingOwner ? ($this->owner_welcome ? ' Their new account has been emailed a link to choose a password.' : ' Their account has been made.') : ''));
            $this->redirectRoute('admin.shops.show', $shop, navigate: true);

            return;
        }

        CurrentShop::set($shop);
        \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget(\App\Models\Referral::COOKIE));

        session()->flash('status', 'Your business is set up! Check your services, team and hours, then publish your website.');

        // A demo starts busy: a year of made-up bookings, clients and reviews (refresh or remove them in Admin).
        if ($shop->is_demo && app(\App\Services\DemoData::class)->canFill($shop)) {
            app(\App\Services\DemoData::class)->fill($shop);
            session()->flash('status', 'Your demo business is set up, with a year of made-up bookings. Publish the website when you are ready to share the link.');
        }

        // With billing on, the next step is adding a card to start the free trial.
        $this->redirectRoute($shop->isSubscribed() ? 'dashboard' : 'dashboard.billing', navigate: true);
    }
}; ?>

@php
    $card = 'rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900';
    $billingOn = app(\App\Services\BillingService::class)->enabled();
@endphp

<div class="mx-auto max-w-5xl">
    <p class="text-sm font-semibold text-brand dark:text-brand-light">List your business</p>
    <flux:heading size="xl" class="mt-1">Set up your business</flux:heading>
    <flux:subheading>It takes about a minute. You can change everything later.</flux:subheading>

    @if ($this->closed())
        <flux:callout icon="pause-circle" variant="warning" class="mt-8" heading="We're not taking new businesses right now">
            <flux:callout.text>
                Please check back soon.
                @if (config('platform.support_email'))
                    Questions? Email <flux:link href="mailto:{{ config('platform.support_email') }}">{{ config('platform.support_email') }}</flux:link>.
                @endif
            </flux:callout.text>
        </flux:callout>
    @else
    <div class="mt-8 grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <form wire:submit="create" class="space-y-6">
            @if ($this->invitedBy)
                <flux:callout icon="gift" variant="success">
                    <flux:callout.heading>{{ $this->invitedBy->name }} invited you</flux:callout.heading>
                    <flux:callout.text>
                        You get {{ config('billing.trial_days') + config('billing.referral_bonus_days') }} days free instead of {{ config('billing.trial_days') }}.
                    </flux:callout.text>
                </flux:callout>
            @endif

            {{-- 1. The business --}}
            <section class="{{ $card }} space-y-5 p-5 sm:p-6">
                <flux:heading size="lg">Your business</flux:heading>
                <flux:input wire:model="name" label="Business name" placeholder="e.g. Sharp Fade Barbers" required autofocus />

                <flux:radio.group wire:model.live="business_type" label="What kind of business is it?" variant="cards" :indicator="false" class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @foreach (\App\Models\BusinessType::names() as $value => $label)
                        <flux:radio :value="$value" :label="$label" />
                    @endforeach
                </flux:radio.group>
            </section>

            {{-- 2. Where --}}
            <section class="{{ $card }} space-y-5 p-5 sm:p-6">
                <div>
                    <flux:heading size="lg">Where clients find you</flux:heading>
                    <flux:text class="mt-1 text-sm">Optional. Shown on your booking page. If you go to your clients or work online, leave the address empty.</flux:text>
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:input wire:model="phone" label="Phone" type="tel" autocomplete="tel" />
                    <flux:input wire:model="address_line1" label="Street address" autocomplete="address-line1" />
                    <flux:input wire:model="city" label="Town / city" autocomplete="address-level2" />
                    <flux:input wire:model="postcode" label="Postcode" autocomplete="postal-code" />
                </div>
            </section>

            {{-- 3. Services --}}
            <section class="{{ $card }} space-y-5 p-5 sm:p-6">
                <div>
                    <flux:heading size="lg">Your services</flux:heading>
                    <flux:text class="mt-1 text-sm">Start with a ready-made menu and change the names, times and prices afterwards, or start empty.</flux:text>
                </div>

                <div class="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="Starter menu">
                    @foreach ($this->templates as $key => $menu)
                        <label wire:key="tpl-{{ $key }}" @class([
                            'flex cursor-pointer gap-3 rounded-lg border p-4 transition',
                            'border-brand bg-mist ring-1 ring-brand dark:border-brand-light dark:bg-brand/10 dark:ring-brand-light' => $template === $key,
                            'border-zinc-200 hover:border-zinc-300 dark:border-zinc-700 dark:hover:border-zinc-600' => $template !== $key,
                        ])>
                            <input type="radio" wire:model.live="template" value="{{ $key }}" class="sr-only" />
                            <flux:icon :name="$menu['icon']" variant="mini" @class(['mt-0.5 size-5 shrink-0', 'text-brand dark:text-brand-light' => $template === $key, 'text-zinc-400' => $template !== $key]) />
                            <span class="min-w-0">
                                <span class="block font-medium">{{ $menu['label'] }}</span>
                                <span class="mt-0.5 block text-sm text-zinc-500 dark:text-zinc-400">
                                    @if ($menu['services'])
                                        {{ implode(', ', array_slice($menu['services'], 0, 3)) }}{{ count($menu['services']) > 3 ? ' and '.(count($menu['services']) - 3).' more' : '' }}
                                    @else
                                        Add your own services
                                    @endif
                                </span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </section>

            {{-- 4. You --}}
            <section class="{{ $card }} p-5 sm:p-6">
                <flux:switch wire:model="i_work_here" :label="'I see clients myself'"
                    :description="'Adds you to the team as '.(preg_match('/^[aeiou]/i', $this->staffNoun) ? 'an ' : 'a ').$this->staffNoun.', so clients can book with you. Leave it off if you only manage the business.'" />
            </section>

            @if (auth()->user()->is_admin)
                <section class="{{ $card }} space-y-5 border-dashed p-5 sm:p-6">
                    <div>
                        <flux:heading size="lg">Admin options</flux:heading>
                        <flux:text class="mt-1 text-sm">Only platform admins see this.</flux:text>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="owner_email" type="email" label="Owner's email" placeholder="{{ auth()->user()->email }}"
                            description="Leave blank to own it yourself. If they don't have an account, one is made." />
                        <flux:input wire:model="owner_name" label="Owner's name" description="Only needed for a new account." />
                    </div>
                    <flux:checkbox wire:model="owner_welcome" label="Email a new owner a link to choose their password" />
                    <flux:text class="text-sm">With an owner set, "I see clients myself" adds the owner to the team, not you.</flux:text>
                    <flux:separator variant="subtle" />
                    <flux:switch wire:model="demo" label="Demo shop"
                        description="For showing people what a site looks like. It won't appear in search, on the homepage or in search engines, and it's free. It starts with a year of made-up bookings, clients and reviews. Anyone with the link can still open it." />
                </section>
            @endif

            <div class="flex flex-wrap items-center gap-4">
                <flux:button type="submit" variant="primary" icon-trailing="arrow-right">Create my business</flux:button>
            </div>
        </form>

        {{-- What happens next --}}
        <aside class="{{ $card }} hidden p-5 lg:sticky lg:top-6 lg:block">
            <flux:heading>What happens next</flux:heading>
            <ol class="mt-4 space-y-4 text-sm">
                @foreach ([
                    ['Check your services', 'Set your prices and times, and add anything we missed.'],
                    ['Add your team and hours', 'Everyone who takes bookings, and when.'],
                    ['Publish your booking page', 'Pick a design, then share your link.'],
                ] as $i => [$title, $text])
                    <li class="flex gap-3">
                        <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-brand text-xs font-bold text-white">{{ $i + 1 }}</span>
                        <span>
                            <span class="block font-medium">{{ $title }}</span>
                            <span class="text-zinc-500 dark:text-zinc-400">{{ $text }}</span>
                        </span>
                    </li>
                @endforeach
            </ol>
            @if ($billingOn && config('billing.trial_days') > 0)
                <div class="mt-5 rounded-lg bg-mist p-3 text-sm text-ink dark:bg-brand/10 dark:text-white">
                    Your first {{ (int) config('billing.trial_days') + ($this->invitedBy ? (int) config('billing.referral_bonus_days') : 0) }} days are free.
                </div>
            @endif
        </aside>
    </div>
    @endif
</div>
