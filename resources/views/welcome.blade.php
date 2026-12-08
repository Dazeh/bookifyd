@php
    use App\Support\Money;

    $app = config('app.name');
    $textsForAll = config('platform.sms') === 'all';   // only promise texts when every shop gets them
    $joinUrl = auth()->check() ? route('shop.create') : route('register', ['type' => 'business']);
    $money = fn (int $minor) => Money::format($minor, $prices['currency'] ?? 'gbp');
    $siteAddress = config('booking.shop_domain') ? 'your-name.'.config('booking.shop_domain') : 'its own page on '.$app;

    // Shown on the page and given to search engines and AI assistants as an FAQ (StructuredData::faq).
    $faq = [
        "What is $app?" => "$app is an online booking platform for barbers, hair and nail salons, beauty studios, personal trainers and other local businesses. Clients find a business and book an appointment online at any hour; businesses get their own booking website, a diary for their team, card deposits and automatic reminders.",
        "How much does $app cost for a business?" => $prices
            ? 'One plan: '.$money($prices['base']).' a month, including '.$included.' '.Str::plural('team member', $included).', and '.$money($prices['extra']).' a month for each extra team member. There are no booking fees'.($trialDays ? ", and the first $trialDays days are free" : '').'. Cancel any time.'
            : "$app is free for businesses while we're getting started. No card is needed to sign up.",
        'Do I need my own website?' => "No. Every business gets a booking website at $siteAddress, with a choice of designs, its services and prices, team, reviews, opening hours and a map. Clients book straight from it.",
        'How do deposits work?' => "Businesses can take a card deposit, a fixed amount or a percentage, when a client books. It is paid through Stripe straight into the business's own account, which helps stop no-shows.",
        "What kinds of businesses use $app?" => 'Barbers, hair salons, nail salons, beauty and lash studios, personal trainers and other appointment-based businesses.',
        "Do my clients pay to book?" => "No. Booking is free for clients. Some businesses ask for a card deposit when you book, which is paid to the business and comes off the price of your appointment.",
    ];
@endphp

<x-layouts.public :full-title="$app.' – Book local appointments online'"
    :schema="[...\App\Support\StructuredData::platform(), \App\Support\StructuredData::faq($faq)]">

    {{-- ============================================================ Hero --}}
    {{-- For businesses: what they get, and the way in. (The client-first version with a search box is in backups/.) --}}
    <section class="relative isolate overflow-hidden bg-mist text-ink dark:bg-ink dark:text-white">
        <div class="absolute inset-0 -z-10 [background:radial-gradient(50rem_28rem_at_85%_10%,rgb(130_76_156/0.16),transparent),radial-gradient(36rem_24rem_at_0%_100%,rgb(130_76_156/0.10),transparent)] dark:[background:radial-gradient(50rem_28rem_at_85%_10%,rgb(130_76_156/0.35),transparent)]"></div>
        {{-- The logo's four rows, large and faint, behind the diary --}}
        <svg class="absolute -right-24 top-1/2 -z-10 hidden w-[42rem] -translate-y-1/2 text-brand opacity-[0.045] lg:block dark:opacity-[0.1]" viewBox="0 0 140 100" fill="currentColor" aria-hidden="true">
            <circle cx="8" cy="10" r="7" /><rect x="22" y="3" width="80" height="14" rx="7" />
            <circle cx="20" cy="37" r="7" /><rect x="34" y="30" width="96" height="14" rx="7" />
            <circle cx="8" cy="63" r="7" /><rect x="22" y="56" width="80" height="14" rx="7" />
            <circle cx="20" cy="90" r="7" /><rect x="34" y="83" width="96" height="14" rx="7" />
        </svg>

        <div class="mx-auto grid max-w-6xl grid-cols-1 items-center gap-14 px-4 py-20 sm:py-24 lg:grid-cols-[1.1fr_0.9fr] lg:py-28">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-brand dark:text-brand-light">Online booking for barbers, salons and local pros</p>
                <h1 class="mt-3 text-4xl font-extrabold tracking-tight sm:text-6xl sm:leading-[1.05]">
                    Fill your diary,<br>
                    <span class="text-brand dark:text-brand-light">not your phone.</span>
                </h1>
                <p class="mt-6 max-w-xl text-lg text-ink/70 dark:text-white/70">
                    Your own booking website, a diary for your whole team and card deposits that stop no-shows. Clients book themselves in, day or night, while you get on with the work.
                </p>

                <div class="mt-8 flex flex-wrap items-center gap-3">
                    <a href="{{ $joinUrl }}" class="rounded-xl bg-brand px-6 py-3.5 text-sm font-semibold text-white shadow-lg shadow-brand/25 transition hover:bg-brand-dark">
                        {{ $prices && $trialDays ? "Start your $trialDays-day free trial" : 'Get started free' }}
                    </a>
                    <a href="#pricing" class="rounded-xl border border-ink/15 bg-white px-6 py-3.5 text-sm font-semibold text-ink transition hover:border-brand/40 hover:text-brand dark:border-white/15 dark:bg-white/5 dark:text-white dark:hover:text-brand-light">
                        See pricing
                    </a>
                </div>

                <ul class="mt-8 flex flex-wrap gap-x-6 gap-y-2 text-sm text-ink/70 dark:text-white/70">
                    @foreach (['Set up in an afternoon', 'No booking fees', 'Cancel any time'] as $point)
                        <li class="flex items-center gap-1.5"><flux:icon.check class="size-4 text-brand dark:text-brand-light" /> {{ $point }}</li>
                    @endforeach
                </ul>
            </div>

            {{-- A day in the diary, with a booking arriving --}}
            <div class="relative mx-auto w-full max-w-sm lg:max-w-none" aria-hidden="true">
                <div class="relative rounded-3xl border border-ink/5 bg-white p-5 text-ink shadow-2xl shadow-brand/20 lg:rotate-1 dark:shadow-black/50">
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="font-semibold">Today</div>
                            <div class="text-xs text-ink/60">Wed 8 Jan · 6 bookings</div>
                        </div>
                        <div class="rounded-lg bg-mist px-3 py-1.5 text-right">
                            <div class="text-[11px] text-ink/60">Takings</div>
                            <div class="text-sm font-semibold">£164</div>
                        </div>
                    </div>

                    <div class="mt-4 space-y-1.5 text-sm">
                        @foreach ([
                            ['09:30', 'Jamie R.', 'Skin fade', 'Dan', false],
                            ['10:00', 'Chris M.', 'Beard trim', 'Ella', false],
                            ['10:30', 'Alex P.', 'Skin fade', 'Dan', true],
                            ['11:15', 'Sam K.', 'Classic cut', 'Ella', false],
                            ['13:00', 'Jordan T.', 'Hot towel shave', 'Dan', false],
                        ] as [$time, $client, $service, $staff, $new])
                            <div @class(['flex items-center gap-3 rounded-xl border px-3 py-2', 'border-brand bg-brand/5' => $new, 'border-ink/10' => ! $new])>
                                <span class="w-11 shrink-0 font-semibold tabular-nums">{{ $time }}</span>
                                <span class="min-w-0 flex-1 truncate"><span class="font-medium">{{ $client }}</span> <span class="text-ink/60">· {{ $service }}</span></span>
                                <span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs font-medium', 'bg-brand text-white' => $new, 'bg-mist text-ink/70' => ! $new])>{{ $new ? 'New' : $staff }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="absolute -bottom-10 -left-4 flex items-center gap-3 rounded-2xl border border-ink/5 bg-white px-4 py-3 text-ink shadow-xl shadow-brand/15 sm:-left-10 lg:-rotate-2">
                    <span class="flex size-8 items-center justify-center rounded-full bg-brand text-white"><flux:icon.check class="size-4" /></span>
                    <span class="text-sm"><span class="block font-semibold">New booking · 10:30</span><span class="text-ink/60">£5 deposit paid</span></span>
                </div>
            </div>
        </div>
    </section>

    {{-- ============================================================ Who it's for --}}
    @php($types = \App\Models\BusinessType::plurals())
    @if ($types)
        <section class="border-b border-zinc-200 bg-white py-6 dark:border-zinc-800 dark:bg-zinc-950">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-center gap-x-3 gap-y-2 px-4 text-sm text-zinc-500">
                <span>Made for</span>
                @foreach ($types as $plural)
                    <span class="rounded-full bg-mist px-3 py-1 font-medium text-ink dark:bg-zinc-900 dark:text-white">{{ $plural }}</span>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ============================================================ How it works --}}
    <section class="mx-auto max-w-6xl px-4 py-20">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold text-brand dark:text-brand-light">How it works</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight">Up and running in an afternoon</h2>
        </div>

        <div class="mt-10 grid gap-6 md:grid-cols-3">
            @foreach ([
                ['building-storefront', 'Add your business', 'Pick your type of business and get a starter menu of services and prices to edit, not a blank page.'],
                ['paint-brush', 'Make your website', 'Choose a design, add your photos and colours, and publish'.(config('booking.shop_domain') ? ' at your-name.'.config('booking.shop_domain') : '').'.'],
                ['share', 'Share your link', 'Put it in your Instagram bio, on Google and in WhatsApp. Clients book themselves in from then on.'],
            ] as $i => [$icon, $title, $text])
                <div class="relative rounded-2xl bg-white p-6 dark:bg-zinc-900">
                    <div class="flex items-center justify-between">
                        <span class="flex size-11 items-center justify-center rounded-xl bg-brand/10 text-brand dark:bg-brand/20 dark:text-brand-light">
                            <flux:icon :name="$icon" class="size-5" />
                        </span>
                        <span class="text-4xl font-extrabold text-brand/15 dark:text-white/10">{{ $i + 1 }}</span>
                    </div>
                    <h3 class="mt-5 font-semibold">{{ $title }}</h3>
                    <p class="mt-1.5 text-sm text-zinc-600 dark:text-zinc-400">{{ $text }}</p>
                </div>
            @endforeach
        </div>
    </section>

    {{-- ============================================================ Shops --}}
    @if ($featured->isNotEmpty())
        <section class="border-y border-zinc-200 bg-white py-20 dark:border-zinc-800 dark:bg-zinc-950">
            <div class="mx-auto max-w-6xl px-4">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold text-brand dark:text-brand-light">Already on {{ $app }}</p>
                        <h2 class="mt-2 text-3xl font-bold tracking-tight">Businesses taking bookings</h2>
                    </div>
                    <a href="{{ route('explore') }}" class="group inline-flex items-center gap-1.5 text-sm font-medium hover:text-brand dark:hover:text-brand-light" wire:navigate>
                        See them all <flux:icon.arrow-right class="size-4 transition group-hover:translate-x-0.5" />
                    </a>
                </div>
                <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($featured as $shop)
                        @include('partials.shop-card', ['shop' => $shop])
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- ============================================================ For business --}}
    <section id="for-business" class="scroll-mt-16 py-24">
        <div class="mx-auto max-w-6xl px-4">
            <div class="grid items-center gap-14 lg:grid-cols-2">
                <div>
                    <p class="text-sm font-semibold text-brand dark:text-brand-light">For businesses</p>
                    <h2 class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">Everything you need to fill your diary</h2>
                    <p class="mt-4 text-lg text-zinc-600 dark:text-zinc-400">
                        Bookings, payments, your team and your clients in one place. No tech skills needed, and it all runs from your phone.
                    </p>
                    <ul class="mt-8 space-y-3 text-sm">
                        @foreach ([
                            'A website with your name on it, from a choice of designs',
                            'Clients book themselves in, day or night',
                            'Deposits paid straight to your own bank account',
                            $textsForAll ? 'Email and text reminders sent for you, so fewer no-shows' : 'Reminders sent for you, so fewer no-shows',
                            'Reviews and rebooking reminders that bring clients back',
                        ] as $point)
                            <li class="flex gap-3">
                                <flux:icon.check-circle class="size-5 shrink-0 text-brand dark:text-brand-light" />
                                <span>{{ $point }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-10 flex flex-wrap items-center gap-4">
                        <flux:button variant="primary" :href="$joinUrl">{{ $prices && $trialDays ? "Start your $trialDays-day free trial" : 'List your business' }}</flux:button>
                        <a href="#pricing" class="text-sm font-medium hover:text-brand dark:hover:text-brand-light">See pricing</a>
                    </div>
                </div>

                {{-- A shop website, in a browser window, with a review arriving --}}
                <div class="relative" aria-hidden="true">
                    <div class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-2xl shadow-brand/15 dark:border-zinc-800 dark:bg-zinc-900 dark:shadow-black/40">
                        <div class="flex items-center gap-2 border-b border-zinc-200 bg-zinc-50 px-4 py-3 dark:border-zinc-800 dark:bg-zinc-950">
                            <span class="size-2.5 rounded-full bg-red-300"></span>
                            <span class="size-2.5 rounded-full bg-amber-300"></span>
                            <span class="size-2.5 rounded-full bg-green-300"></span>
                            <span class="ml-3 flex flex-1 items-center gap-1.5 truncate rounded-md bg-white px-3 py-1 text-xs text-zinc-500 dark:bg-zinc-900">
                                <flux:icon.lock-closed variant="micro" class="size-3 shrink-0 text-green-600" />
                                {{ \App\Models\Shop::urlForSlug('the-gents-room') }}
                            </span>
                        </div>

                        {{-- Hero: dark, with a warm glow and faint barber-pole stripes --}}
                        <div class="relative isolate overflow-hidden bg-[#1c1917] px-6 pb-8 pt-5 text-white">
                            <div class="absolute inset-0 -z-10 [background:radial-gradient(22rem_12rem_at_80%_0%,rgb(251_191_36/0.22),transparent),repeating-linear-gradient(135deg,rgb(255_255_255/0.035)_0_12px,transparent_12px_24px)]"></div>
                            <div class="flex items-center justify-between text-[11px] text-stone-300">
                                <span class="flex size-7 items-center justify-center rounded-full bg-amber-400 text-[10px] font-bold text-stone-900">GR</span>
                                <span class="flex gap-4"><span>Services</span><span>Team</span><span>Reviews</span></span>
                            </div>
                            <div class="mt-7 text-center">
                                <div class="text-[11px] uppercase tracking-[0.3em] text-amber-300/90">Est. 2019 · Belfast</div>
                                <div class="mt-2 text-2xl font-semibold tracking-wide">THE GENTS' ROOM</div>
                                <div class="mt-1 text-sm text-stone-300">Classic cuts &amp; hot towel shaves</div>
                                <div class="mt-3 flex items-center justify-center gap-1.5 text-xs">
                                    <span class="flex text-amber-400">@for ($i = 0; $i < 5; $i++)<flux:icon.star variant="micro" class="size-3.5" />@endfor</span>
                                    <span class="font-semibold">4.9</span><span class="text-stone-400">· 128 reviews</span>
                                </div>
                                <div class="mt-5 flex flex-wrap items-center justify-center gap-2">
                                    <span class="rounded-md bg-amber-400 px-4 py-2 text-xs font-semibold text-stone-900 shadow-lg shadow-amber-500/30">Book now</span>
                                    <span class="flex items-center gap-1.5 rounded-md border border-white/15 bg-white/5 px-3 py-2 text-xs text-stone-200">
                                        <span class="size-1.5 rounded-full bg-green-400"></span> Next free: today, 14:30
                                    </span>
                                </div>
                            </div>
                        </div>

                        {{-- The team --}}
                        <div class="flex items-center gap-3 border-b border-zinc-100 px-5 py-3 text-xs dark:border-zinc-800">
                            <span class="flex -space-x-2">
                                @foreach ([['D', 'bg-amber-500'], ['E', 'bg-rose-400'], ['M', 'bg-sky-500']] as [$initial, $colour])
                                    <span class="flex size-7 items-center justify-center rounded-full border-2 border-white font-semibold text-white dark:border-zinc-900 {{ $colour }}">{{ $initial }}</span>
                                @endforeach
                            </span>
                            <span class="text-zinc-600 dark:text-zinc-400">Book with <span class="font-medium text-zinc-900 dark:text-white">Dan, Ella or Marco</span></span>
                        </div>

                        {{-- Services (room underneath for the review card) --}}
                        <div class="grid gap-2 p-5 pb-16 text-sm">
                            @foreach ([['Classic cut', '45 min', '£22', false], ['Skin fade', '30 min', '£20', true], ['Hot towel shave', '30 min', '£18', false]] as [$name, $length, $price, $popular])
                                <div @class(['flex items-center justify-between gap-3 rounded-lg border px-4 py-3', 'border-amber-300 bg-amber-50/60 dark:border-amber-500/40 dark:bg-amber-500/5' => $popular, 'border-zinc-200 dark:border-zinc-800' => ! $popular])>
                                    <span class="min-w-0">
                                        <span class="font-medium">{{ $name }}</span>
                                        @if ($popular)<span class="ml-1.5 rounded-full bg-amber-400 px-1.5 py-0.5 text-[10px] font-semibold text-stone-900">Popular</span>@endif
                                        <span class="block text-xs text-zinc-500">{{ $length }}</span>
                                    </span>
                                    <span class="flex shrink-0 items-center gap-3">
                                        <span class="font-semibold">{{ $price }}</span>
                                        <span class="rounded-md bg-[#1c1917] px-2.5 py-1 text-xs font-semibold text-white dark:bg-white dark:text-stone-900">Book</span>
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- A new review, just in --}}
                    <div class="absolute -bottom-6 -right-3 max-w-[15rem] rounded-2xl border border-zinc-100 bg-white p-3.5 text-zinc-900 shadow-xl shadow-brand/15 sm:-right-8 lg:rotate-2 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        <div class="flex items-center gap-2">
                            <span class="flex size-7 items-center justify-center rounded-full bg-brand text-xs font-semibold text-white">JR</span>
                            <span class="flex text-amber-400">@for ($i = 0; $i < 5; $i++)<flux:icon.star variant="micro" class="size-3.5" />@endfor</span>
                        </div>
                        <p class="mt-2 text-xs leading-snug">“Best fade in town, and booking took ten seconds.”</p>
                    </div>
                </div>
            </div>

            <div class="mt-20 grid gap-x-8 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([
                    ['paint-brush', 'Your own website', 'Pick a design, add your photos and colours, and drag sections into place.'],
                    ['calendar-days', 'Online booking 24/7', 'Live availability for everyone on your team, on any device.'],
                    ['banknotes', 'Deposits that stop no-shows', 'A fixed, percentage or full deposit by card, paid straight to you with Stripe.'],
                    ['bell-alert', 'Automatic reminders', $textsForAll
                        ? 'Confirmations and reminders by email and text go out on their own, so clients turn up.'
                        : 'Confirmation and reminder emails go out on their own, so clients turn up.'],
                    ['star', 'Verified reviews', 'Clients are asked for a review after their visit, and their stars show on your website.'],
                    ['arrow-path', 'Rebooking & waitlist', "Clients get a nudge when they're due back, and a waitlist tells them when a slot opens up."],
                    ['arrows-right-left', 'Calendar sync', 'Bookings appear in Google, Apple or Outlook Calendar, and your own plans block out time.'],
                    ['user-group', 'Team & rota', 'Invite your team by email. Working hours, holidays and the services each person offers.'],
                    ['chart-bar', 'Clients & insights', 'Visit history and notes for every client, plus your bookings, takings and busiest times.'],
                ] as [$icon, $title, $text])
                    <div class="flex gap-4">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand text-white">
                            <flux:icon :name="$icon" class="size-5" />
                        </span>
                        <div>
                            <h3 class="font-semibold">{{ $title }}</h3>
                            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $text }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ============================================================ Pricing --}}
    <section id="pricing" class="scroll-mt-16 border-t border-zinc-200 bg-white py-24 dark:border-zinc-800 dark:bg-zinc-950">
        <div class="mx-auto max-w-6xl px-4">
            <div class="mx-auto max-w-2xl text-center">
                <p class="text-sm font-semibold text-brand dark:text-brand-light">Pricing</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">One simple plan</h2>
                <p class="mt-4 text-zinc-600 dark:text-zinc-400">Everything included. Pay for the team you have, and nothing for the bookings you take.</p>
            </div>

            <div class="mx-auto mt-12 max-w-lg rounded-3xl bg-mist p-8 dark:bg-zinc-900 sm:p-10">
                @if ($prices)
                    <div class="flex items-baseline gap-2">
                        <span class="text-5xl font-bold tracking-tight">{{ $money($prices['base']) }}</span>
                        <span class="text-zinc-500">/ month</span>
                    </div>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                        Includes {{ $included }} {{ Str::plural('team member', $included) }}. Each extra team member is {{ $money($prices['extra']) }} a month.
                    </p>
                @else
                    <div class="text-5xl font-bold tracking-tight">Free</div>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Free while we're getting started. No card needed.</p>
                @endif

                <ul class="mt-8 space-y-3 text-sm">
                    @foreach ([
                        'Your own booking website and designs',
                        'Unlimited bookings and clients',
                        'Card deposits paid straight to you',
                        $textsForAll ? 'Email and text reminders' : 'Email confirmations and reminders',
                        'Reviews, rebooking reminders and a waitlist',
                        'Diary, team rota, client records and insights',
                        'Calendar sync, and an app for your phone',
                    ] as $item)
                        <li class="flex gap-3"><flux:icon.check class="size-5 shrink-0 text-brand dark:text-brand-light" /> {{ $item }}</li>
                    @endforeach
                </ul>

                <a href="{{ $joinUrl }}" class="mt-10 block rounded-xl bg-brand px-5 py-3 text-center text-sm font-semibold text-white transition hover:bg-brand-dark">
                    {{ $prices && $trialDays ? "Start your $trialDays-day free trial" : 'Get started' }}
                </a>
                @if ($prices && $trialDays)
                    <p class="mt-3 text-center text-xs text-zinc-500">Cancel any time before the trial ends and you won't be charged.</p>
                @endif
            </div>
        </div>
    </section>

    {{-- ============================================================ FAQ --}}
    <section id="faq" class="scroll-mt-16 py-24">
        <div class="mx-auto max-w-3xl px-4">
            <div class="text-center">
                <p class="text-sm font-semibold text-brand dark:text-brand-light">Questions</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">Frequently asked questions</h2>
            </div>
            <div class="mt-12 divide-y divide-zinc-200 dark:divide-zinc-800">
                @foreach ($faq as $question => $answer)
                    <details class="group py-5">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold [&::-webkit-details-marker]:hidden">
                            <h3>{{ $question }}</h3>
                            <flux:icon.chevron-down class="size-5 shrink-0 text-zinc-400 transition group-open:rotate-180" />
                        </summary>
                        <p class="mt-3 text-zinc-600 dark:text-zinc-400">{{ $answer }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ============================================================ Closing --}}
    {{-- The lockup on dark: Plum Ink, white wordmark, purple icon. --}}
    <section class="px-4 py-20">
        <div class="relative isolate mx-auto max-w-6xl overflow-hidden rounded-3xl bg-ink px-6 py-16 text-center text-white sm:px-16">
            <div class="absolute inset-0 -z-10 [background:radial-gradient(40rem_20rem_at_50%_120%,rgb(130_76_156/0.55),transparent)]"></div>
            <x-brand-logo class="mx-auto h-10 text-white sm:h-12" />
            <p class="mt-4 text-2xl font-semibold text-brand-light sm:text-3xl">Booked. Done.</p>
            <p class="mx-auto mt-4 max-w-xl text-white/70">Put your business online today, and let clients book themselves in.</p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <a href="{{ $joinUrl }}" class="rounded-xl bg-brand px-5 py-3 text-sm font-semibold text-white transition hover:bg-brand-dark">{{ $prices && $trialDays ? "Start your $trialDays-day free trial" : 'Get started free' }}</a>
                <a href="#pricing" class="rounded-xl bg-white px-5 py-3 text-sm font-semibold text-ink transition hover:bg-mist">See pricing</a>
            </div>
        </div>
    </section>
</x-layouts.public>
