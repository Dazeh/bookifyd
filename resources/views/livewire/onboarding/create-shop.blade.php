<?php

use App\Models\Shop;
use App\Models\WorkingHour;
use App\Support\CurrentShop;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.onboarding'), Title('Set up your business')] class extends Component {
    /** One question at a time: see STEPS. */
    public int $step = 1;

    public const STEPS = [1 => 'Your business', 2 => 'Location', 3 => 'Services', 4 => 'Opening hours', 5 => 'Your role'];

    public string $name = '';
    public string $business_type = 'barber';
    public string $phone = '';
    public string $address_line1 = '';
    public string $city = '';
    public string $postcode = '';
    public bool $i_work_here = true;

    /** Opening hours by day of the week (0 = Sunday): open, from, until. Starts Mon–Fri 9–5:30, Sat 9–4. */
    public array $hours = [];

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
        foreach (range(0, 6) as $dow) {
            $this->hours[$dow] = ['open' => $dow !== 0, 'starts' => '09:00', 'ends' => $dow === 6 ? '16:00' : '17:30'];
        }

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

    /** The rules for each step's questions. */
    private function stepRules(int $step): array
    {
        return match ($step) {
            1 => [
                'name' => ['required', 'string', 'max:120'],
                'business_type' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Models\BusinessType::names()))],
            ],
            2 => [
                'phone' => ['nullable', 'string', 'max:40'],
                'address_line1' => ['nullable', 'string', 'max:255'],
                'city' => ['nullable', 'string', 'max:120'],
                'postcode' => ['nullable', 'string', 'max:20'],
            ],
            3 => ['template' => ['required', 'in:'.implode(',', array_keys(self::TEMPLATES))]],
            4 => [
                'hours' => ['array', 'size:7'],
                'hours.*.open' => ['boolean'],
                'hours.*.starts' => ['required_if_accepted:hours.*.open', 'nullable', 'date_format:H:i'],
                'hours.*.ends' => ['required_if_accepted:hours.*.open', 'nullable', 'date_format:H:i'],
            ],
            default => [],
        };
    }

    /** Check a step's answers, including that each open day closes after it opens. */
    private function validateStep(int $step): array
    {
        if (! $rules = $this->stepRules($step)) {
            return [];
        }

        $validated = $this->validate($rules, [
            'hours.*.starts.required_if_accepted' => 'Add an opening time.',
            'hours.*.ends.required_if_accepted' => 'Add a closing time.',
            'hours.*.starts.date_format' => 'Use a time like 09:00.',
            'hours.*.ends.date_format' => 'Use a time like 17:30.',
        ]);

        if ($step === 4) {
            foreach ($this->hours as $dow => $day) {
                if (! empty($day['open']) && $day['ends'] <= $day['starts']) {
                    throw ValidationException::withMessages(["hours.$dow.ends" => 'Closing time must be after opening time.']);
                }
            }
        }

        return $validated;
    }

    public function next(): void
    {
        $this->validateStep($this->step);
        $this->step = min($this->step + 1, count(self::STEPS));
    }

    public function back(): void
    {
        $this->resetValidation();
        $this->step = max($this->step - 1, 1);
    }

    /** Jump back to a step already done (from the progress bar). */
    public function goTo(int $step): void
    {
        if ($step >= 1 && $step < $this->step) {
            $this->resetValidation();
            $this->step = $step;
        }
    }

    public function create(): void
    {
        abort_if($this->closed(), 403, "We're not taking new businesses right now.");

        // Check every step; if one has a problem, go back to it.
        $validated = [];
        foreach (array_keys(self::STEPS) as $step) {
            try {
                $validated += $this->validateStep($step);
            } catch (ValidationException $e) {
                $this->step = $step;

                throw $e;
            }
        }
        unset($validated['hours']);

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

            foreach ($this->hours as $dow => $day) {
                if (! empty($day['open'])) {
                    WorkingHour::create(['shop_id' => $shop->id, 'day_of_week' => $dow, 'starts_at' => $day['starts'], 'ends_at' => $day['ends']]);
                }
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

        session()->flash('status', 'Your business is set up! Check your services and team, then publish your website.');

        // A demo starts busy: a year of made-up bookings, clients and reviews (refresh or remove them in Admin).
        if ($shop->is_demo && app(\App\Services\DemoData::class)->canFill($shop)) {
            app(\App\Services\DemoData::class)->fill($shop);
            session()->flash('status', 'Your demo business is set up, with a year of made-up bookings. Publish the website when you are ready to share the link.');
        }

        // With billing on, the last step is adding a card to start the free trial.
        $this->redirectRoute($shop->isSubscribed() ? 'dashboard' : 'onboarding.trial', navigate: true);
    }
}; ?>

@php
    $card = 'rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm sm:p-8 dark:border-zinc-700 dark:bg-zinc-900';
    $billingOn = app(\App\Services\BillingService::class)->enabled();
    $trialDays = (int) config('billing.trial_days') + ($this->invitedBy ? (int) config('billing.referral_bonus_days') : 0);
    $steps = $this::STEPS;
    $total = count($steps);
    // Chosen cards in the brand purple (Flux's own accent is near-black here), as before steps.
    $picked = 'data-checked:border-brand! data-checked:bg-mist! data-checked:ring-1 data-checked:ring-brand data-checked:after:bg-transparent!'
        .' dark:data-checked:border-brand-light! dark:data-checked:bg-brand/10! dark:data-checked:ring-brand-light'
        .' [&[data-checked]_[data-flux-icon]]:text-brand! dark:[&[data-checked]_[data-flux-icon]]:text-brand-light!';
    $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'];
@endphp

<div>
    @if ($this->closed())
        <div class="{{ $card }}">
            <flux:heading size="xl">We're not taking new businesses right now</flux:heading>
            <flux:text class="mt-2">
                Please check back soon.
                @if (config('platform.support_email'))
                    Questions? Email <flux:link href="mailto:{{ config('platform.support_email') }}">{{ config('platform.support_email') }}</flux:link>.
                @endif
            </flux:text>
        </div>
    @else
        {{-- Progress --}}
        <nav aria-label="Setup progress" class="mb-8">
            <div class="flex items-center justify-between text-sm">
                <span class="font-semibold text-brand dark:text-brand-light">Step {{ $step }} of {{ $total }}</span>
                <span class="text-zinc-500 dark:text-zinc-400">{{ $steps[$step] }}</span>
            </div>
            <ol class="mt-3 grid gap-1.5" style="grid-template-columns: repeat({{ $total }}, minmax(0, 1fr))">
                @foreach ($steps as $n => $label)
                    <li>
                        <button type="button" wire:click="goTo({{ $n }})" @disabled($n >= $step)
                            aria-label="{{ $label }}{{ $n < $step ? ' (done)' : ($n === $step ? ' (current step)' : '') }}"
                            @if ($n === $step) aria-current="step" @endif
                            @class(['block h-1.5 w-full rounded-full transition',
                                'bg-brand dark:bg-brand-light' => $n <= $step,
                                'cursor-pointer hover:opacity-80' => $n < $step,
                                'bg-zinc-200 dark:bg-zinc-700' => $n > $step])></button>
                    </li>
                @endforeach
            </ol>
        </nav>

        @if ($this->invitedBy && $step === 1)
            <flux:callout icon="gift" variant="success" class="mb-6">
                <flux:callout.heading>{{ $this->invitedBy->name }} invited you</flux:callout.heading>
                <flux:callout.text>
                    You get {{ config('billing.trial_days') + config('billing.referral_bonus_days') }} days free instead of {{ config('billing.trial_days') }}.
                </flux:callout.text>
            </flux:callout>
        @endif

        <form wire:submit="{{ $step < $total ? 'next' : 'create' }}" class="{{ $card }}" wire:key="step-{{ $step }}">
            @switch($step)
                @case(1)
                    <flux:heading size="xl">Let's set up your business</flux:heading>
                    <flux:text class="mt-2">It takes a couple of minutes, and you can change everything later.</flux:text>
                    <div class="mt-8 space-y-6">
                        <flux:input wire:model="name" label="Business name" placeholder="e.g. Sharp Fade Barbers" required autofocus />
                        <flux:radio.group wire:model.live="business_type" label="What kind of business is it?" variant="cards" :indicator="false" class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            @foreach (\App\Models\BusinessType::names() as $value => $label)
                                <flux:radio :value="$value" :label="$label" :class="$picked" />
                            @endforeach
                        </flux:radio.group>
                    </div>
                    @break

                @case(2)
                    <flux:heading size="xl">Where do clients find you?</flux:heading>
                    <flux:text class="mt-2">Shown on your booking page. If you go to your clients or work online, leave the address empty.</flux:text>
                    <div class="mt-8 grid gap-5 sm:grid-cols-2">
                        <flux:input wire:model="address_line1" label="Street address" autocomplete="address-line1" autofocus />
                        <flux:input wire:model="city" label="Town / city" autocomplete="address-level2" />
                        <flux:input wire:model="postcode" label="Postcode" autocomplete="postal-code" />
                        <flux:input wire:model="phone" label="Phone" type="tel" autocomplete="tel" />
                    </div>
                    @break

                @case(3)
                    <flux:heading size="xl">What do you offer?</flux:heading>
                    <flux:text class="mt-2">Start with a ready-made menu and change the names, times and prices afterwards, or start empty.</flux:text>
                    {{-- Flux's own radio cards (like the business type above): reliable to click and keyboard-friendly. --}}
                    <flux:radio.group wire:model.live="template" variant="cards" :indicator="false" aria-label="Starter menu" class="mt-8 grid gap-3 sm:grid-cols-2">
                        @foreach ($this->templates as $key => $menu)
                            <flux:radio wire:key="tpl-{{ $key }}" :value="$key" :icon="$menu['icon']" :label="$menu['label']" :class="$picked"
                                :description="$menu['services']
                                    ? implode(', ', array_slice($menu['services'], 0, 3)).(count($menu['services']) > 3 ? ' and '.(count($menu['services']) - 3).' more' : '')
                                    : 'Add your own services'" />
                        @endforeach
                    </flux:radio.group>
                    @break

                @case(4)
                    <flux:heading size="xl">When are you open?</flux:heading>
                    <flux:text class="mt-2">Clients can book in these hours. You can set breaks, holidays and each person's own hours later.</flux:text>
                    <div class="mt-8 divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($days as $dow => $dayName)
                            <div wire:key="day-{{ $dow }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                                <div class="w-36">
                                    <flux:switch wire:model.live="hours.{{ $dow }}.open" :label="$dayName" />
                                </div>
                                @if ($hours[$dow]['open'] ?? false)
                                    <div class="flex items-center gap-2">
                                        <flux:input type="time" wire:model="hours.{{ $dow }}.starts" size="sm" class="w-32" aria-label="{{ $dayName }} opens" />
                                        <span class="text-sm text-zinc-500">to</span>
                                        <flux:input type="time" wire:model="hours.{{ $dow }}.ends" size="sm" class="w-32" aria-label="{{ $dayName }} closes" />
                                    </div>
                                @else
                                    <span class="text-sm text-zinc-500">Closed</span>
                                @endif
                                @error("hours.$dow.starts") <p class="w-full text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                                @error("hours.$dow.ends") <p class="w-full text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                    @break

                @case(5)
                    <flux:heading size="xl">Last thing: do you see clients?</flux:heading>
                    <flux:text class="mt-2">You can add the rest of your team once you're in.</flux:text>
                    <div class="mt-8 space-y-6">
                        <flux:switch wire:model="i_work_here" :label="'I see clients myself'"
                            :description="'Adds you to the team as '.(preg_match('/^[aeiou]/i', $this->staffNoun) ? 'an ' : 'a ').$this->staffNoun.', so clients can book with you. Leave it off if you only manage the business.'" />

                        @if (auth()->user()->is_admin)
                            <div class="space-y-5 rounded-xl border border-dashed border-zinc-300 p-5 dark:border-zinc-600">
                                <div>
                                    <flux:heading>Admin options</flux:heading>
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
                            </div>
                        @endif

                        {{-- What they've chosen, before creating it. --}}
                        <dl class="space-y-2 rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/60">
                            @foreach ([
                                'Business' => $name.' · '.(\App\Models\BusinessType::names()[$business_type] ?? ''),
                                'Location' => collect([$address_line1, $city, $postcode])->filter()->implode(', ') ?: 'No address',
                                'Services' => $this->templates[$template]['label'] ?? '',
                                'Open' => collect($days)->filter(fn ($d, $dow) => $hours[$dow]['open'] ?? false)->map(fn ($d) => substr($d, 0, 3))->implode(', ') ?: 'No days yet',
                            ] as $label => $value)
                                <div class="flex justify-between gap-4">
                                    <dt class="text-zinc-500 dark:text-zinc-400">{{ $label }}</dt>
                                    <dd class="text-right font-medium">{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                    @break
            @endswitch

            <div class="mt-10 flex items-center justify-between gap-3">
                @if ($step > 1)
                    <flux:button type="button" variant="ghost" icon="arrow-left" wire:click="back">Back</flux:button>
                @else
                    <span></span>
                @endif
                <div class="flex items-center gap-2">
                    @if ($step === 2)
                        <flux:button type="button" variant="ghost" wire:click="next">Skip</flux:button>
                    @endif
                    @if ($step < $total)
                        <flux:button type="submit" variant="primary" icon-trailing="arrow-right">Continue</flux:button>
                    @else
                        <flux:button type="submit" variant="primary" icon-trailing="arrow-right">Create my business</flux:button>
                    @endif
                </div>
            </div>
        </form>

        @if ($billingOn && $trialDays > 0)
            <p class="mt-6 text-center text-sm text-zinc-500 dark:text-zinc-400">Your first {{ $trialDays }} days are free. No charge until your trial ends.</p>
        @endif
    @endif
</div>
