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
        "How do I book an appointment on $app?" => "Search by business name, town, postcode or service, pick a business, choose a service and a time, and confirm. You get a confirmation email straight away and a reminder before your appointment, and you can change or cancel from the link in the email.",
        "Does it cost anything to book?" => "No. Booking is free for clients. Some businesses ask for a card deposit when you book, which is paid to the business and comes off the price of your appointment.",
        "What kinds of businesses use $app?" => 'Barbers, hair salons, nail salons, beauty and lash studios, personal trainers and other appointment-based businesses.',
        "How much does $app cost for a business?" => $prices
            ? 'One plan: '.$money($prices['base']).' a month, including '.$included.' '.Str::plural('team member', $included).', and '.$money($prices['extra']).' a month for each extra team member. There are no booking fees'.($trialDays ? ", and the first $trialDays days are free" : '').'. Cancel any time.'
            : "$app is free for businesses while we're getting started. No card is needed to sign up.",
        'Do I need my own website?' => "No. Every business gets a booking website at $siteAddress, with a choice of designs, its services and prices, team, reviews, opening hours and a map. Clients book straight from it.",
        'How do deposits work?' => "Businesses can take a card deposit, a fixed amount or a percentage, when a client books. It is paid through Stripe straight into the business's own account, which helps stop no-shows.",
    ];
@endphp

<x-layouts.public :full-title="$app.' – Book local appointments online'"
    :schema="[...\App\Support\StructuredData::platform(), \App\Support\StructuredData::faq($faq)]">

    {{-- ============================================================ Hero --}}
    {{-- Lilac Mist with Plum Ink type and Bookifyd Purple accents, as in the logo lockup. --}}
    <section class="relative isolate overflow-hidden bg-mist text-ink dark:bg-ink dark:text-white">
        <div class="absolute inset-0 -z-10 [background:radial-gradient(50rem_28rem_at_85%_10%,rgb(130_76_156/0.16),transparent),radial-gradient(36rem_24rem_at_0%_100%,rgb(130_76_156/0.10),transparent)] dark:[background:radial-gradient(50rem_28rem_at_85%_10%,rgb(130_76_156/0.35),transparent)]"></div>
        {{-- The logo's four rows, large and faint, behind the booking card --}}
        <svg class="absolute -right-24 top-1/2 -z-10 hidden w-[42rem] -translate-y-1/2 text-brand opacity-[0.045] lg:block dark:opacity-[0.1]" viewBox="0 0 140 100" fill="currentColor" aria-hidden="true">
            <circle cx="8" cy="10" r="7" /><rect x="22" y="3" width="80" height="14" rx="7" />
            <circle cx="20" cy="37" r="7" /><rect x="34" y="30" width="96" height="14" rx="7" />
            <circle cx="8" cy="63" r="7" /><rect x="22" y="56" width="80" height="14" rx="7" />
            <circle cx="20" cy="90" r="7" /><rect x="34" y="83" width="96" height="14" rx="7" />
        </svg>

        <div class="mx-auto grid max-w-6xl grid-cols-1 items-center gap-14 px-4 py-20 sm:py-24 lg:grid-cols-[1.1fr_0.9fr] lg:py-28">
            <div class="min-w-0">
                <h1 class="text-4xl font-extrabold tracking-tight sm:text-6xl sm:leading-[1.05]">
                    Find a time. Tap it.<br>
                    <span class="text-brand dark:text-brand-light">Booked. Done.</span>
                </h1>
                <p class="mt-6 max-w-xl text-lg text-ink/70 dark:text-white/70">
                    Book barbers, salons and local professionals near you, at the times they actually have free. Any hour of the day. No phone calls, no waiting.
                </p>

                <form action="{{ route('explore') }}" method="GET" class="mt-8 flex max-w-xl items-center gap-2 rounded-2xl border border-ink/10 bg-white p-2 shadow-xl shadow-brand/10 dark:border-white/10">
                    <flux:icon.magnifying-glass class="ml-2 size-5 shrink-0 text-ink/40" />
                    <label for="home-search" class="sr-only">Search</label>
                    <input id="home-search" name="q" placeholder="Business, town, postcode or service"
                        class="min-w-0 flex-1 border-0 bg-transparent px-1 py-2.5 text-ink placeholder-ink/50 focus:outline-none focus:ring-0" />
                    <button class="rounded-xl bg-brand px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-dark">Search</button>
                </form>

                {{-- The first few types (admin → Business types sets the order); wraps rather than cutting any off. --}}
                @php($browseTypes = \App\Models\BusinessType::plurals())
                <div class="mt-4 flex flex-wrap items-center gap-1.5 text-[13px] text-ink/60 dark:text-white/60">
                    <span class="mr-0.5">Browse:</span>
                    @foreach (array_slice($browseTypes, 0, 4, true) as $value => $label)
                        <a href="{{ route('explore', ['type' => $value]) }}" class="rounded-full border border-ink/10 bg-white px-2.5 py-1 font-medium whitespace-nowrap text-ink transition hover:border-brand/40 hover:text-brand dark:border-white/10 dark:bg-white/10 dark:text-white dark:hover:text-brand-light" wire:navigate>{{ $label }}</a>
                    @endforeach
                    @if (count($browseTypes) > 4)
                        <a href="{{ route('explore') }}" class="px-1.5 py-1 font-medium whitespace-nowrap text-brand transition hover:text-brand-dark dark:text-brand-light" wire:navigate>All types &rarr;</a>
                    @endif
                </div>

                @if ($cities->isNotEmpty())
                    <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-ink/60 dark:text-white/60">
                        <span>Popular:</span>
                        @foreach ($cities as $city)
                            <a href="{{ route('explore', ['q' => $city]) }}" class="rounded-full border border-ink/10 px-3 py-1 text-ink/80 transition hover:border-brand/40 hover:text-brand dark:border-white/10 dark:text-white/80 dark:hover:text-brand-light" wire:navigate>{{ $city }}</a>
                        @endforeach
                    </div>
                @endif

                <a href="#for-business" class="group mt-10 inline-flex items-center gap-2 text-sm font-semibold text-brand hover:text-brand-dark dark:text-brand-light dark:hover:text-white">
                    Take appointments? Get your own booking website
                    <flux:icon.arrow-right class="size-4 transition group-hover:translate-x-0.5" />
                </a>
            </div>

            {{-- A picture of booking, built from the real look of the booking steps --}}
            <div class="relative mx-auto w-full max-w-sm lg:max-w-none" aria-hidden="true">
                <div class="relative rounded-3xl border border-ink/5 bg-white p-5 text-ink shadow-2xl shadow-brand/20 lg:rotate-1 dark:shadow-black/50">
                    <div class="flex items-center gap-3">
                        <div class="flex size-10 items-center justify-center rounded-xl bg-ink text-sm font-bold text-white">SF</div>
                        <div>
                            <div class="font-semibold">Sharp Fade Barbers</div>
                            <div class="text-xs text-ink/60">Choose a time</div>
                        </div>
                    </div>

                    <div class="mt-4 flex items-center justify-between rounded-xl bg-mist px-3 py-2.5 text-sm">
                        <span><span class="font-medium">Skin fade</span> <span class="text-ink/60">· 30 min</span></span>
                        <span class="font-semibold">£20</span>
                    </div>

                    <div class="mt-4 grid grid-cols-5 gap-1.5 text-center text-xs">
                        @foreach (['Mon' => 6, 'Tue' => 7, 'Wed' => 8, 'Thu' => 9, 'Fri' => 10] as $day => $date)
                            <div @class(['rounded-lg py-2', 'bg-ink text-white' => $date === 8, 'bg-mist text-ink/70' => $date !== 8])>
                                <div class="opacity-70">{{ $day }}</div>
                                <div class="text-sm font-semibold">{{ $date }}</div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-3 grid grid-cols-3 gap-1.5 text-sm">
                        @foreach (['09:30', '10:00', '10:30', '11:15', '13:00', '14:45'] as $time)
                            <div @class(['rounded-lg border py-2 text-center font-medium',
                                'border-brand bg-brand text-white' => $time === '10:30',
                                'border-ink/10 text-ink/80' => $time !== '10:30'])>{{ $time }}</div>
                        @endforeach
                    </div>

                    <div class="mt-4 rounded-xl bg-ink py-3 text-center text-sm font-semibold text-white">Confirm booking</div>
                </div>

                <div class="absolute -bottom-6 -left-4 flex items-center gap-3 rounded-2xl border border-ink/5 bg-white px-4 py-3 text-ink shadow-xl shadow-brand/15 sm:-left-10 lg:-rotate-2">
                    <span class="flex size-8 items-center justify-center rounded-full bg-brand text-white"><flux:icon.check class="size-4" /></span>
                    <span class="text-sm"><span class="block font-semibold">Booked. Done.</span><span class="text-ink/60">Wed 8 Jan, 10:30</span></span>
                </div>
            </div>
        </div>
    </section>

    {{-- ============================================================ How it works --}}
    <section class="mx-auto max-w-6xl px-4 py-20">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold text-brand dark:text-brand-light">How it works</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight">Booked in three taps</h2>
        </div>

        <div class="mt-10 grid gap-6 md:grid-cols-3">
            @foreach ([
                ['magnifying-glass', 'Find who you need', 'Search by name, town or service and see each business’s services, prices and team.'],
                ['clock', 'Pick a time that suits', 'Live availability for everyone on the team, so the time you choose is really free.'],
                ['check-badge', 'You’re booked', 'Instant confirmation by email, a reminder before you go, and easy changes online.'],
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
                        <p class="text-sm font-semibold text-brand dark:text-brand-light">New on {{ $app }}</p>
                        <h2 class="mt-2 text-3xl font-bold tracking-tight">Recently joined</h2>
                    </div>
                    <a href="{{ route('explore') }}" class="group inline-flex items-center gap-1.5 text-sm font-medium hover:text-brand dark:hover:text-brand-light" wire:navigate>
                        Browse everyone <flux:icon.arrow-right class="size-4 transition group-hover:translate-x-0.5" />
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
                        Your own booking website, a diary for the whole team and deposits that stop no-shows. Set up in an afternoon, no tech skills needed, and run it all from your phone.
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

                {{-- A shop website, in a browser window --}}
                <div class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-xl shadow-zinc-200/60 dark:border-zinc-800 dark:bg-zinc-900 dark:shadow-black/30" aria-hidden="true">
                    <div class="flex items-center gap-2 border-b border-zinc-200 bg-zinc-50 px-4 py-3 dark:border-zinc-800 dark:bg-zinc-950">
                        <span class="size-2.5 rounded-full bg-zinc-300 dark:bg-zinc-700"></span>
                        <span class="size-2.5 rounded-full bg-zinc-300 dark:bg-zinc-700"></span>
                        <span class="size-2.5 rounded-full bg-zinc-300 dark:bg-zinc-700"></span>
                        <span class="ml-3 flex-1 truncate rounded-md bg-white px-3 py-1 text-xs text-zinc-500 dark:bg-zinc-900">{{ \App\Models\Shop::urlForSlug('your-shop') }}</span>
                    </div>
                    <div class="bg-[#1c1917] px-6 py-10 text-center text-white">
                        <div class="text-xs uppercase tracking-[0.25em] text-amber-300/80">Est. 2019</div>
                        <div class="mt-2 text-2xl font-semibold tracking-wide">THE GENTS' ROOM</div>
                        <div class="mt-1 text-sm text-stone-300">Classic cuts & hot towel shaves</div>
                        <div class="mt-5 inline-block rounded bg-amber-400 px-4 py-2 text-xs font-semibold text-stone-900">Book now</div>
                    </div>
                    <div class="grid gap-2 p-5 text-sm">
                        @foreach ([['Classic cut', '45 min', '£22'], ['Skin fade', '30 min', '£20'], ['Hot towel shave', '30 min', '£18']] as [$name, $length, $price])
                            <div class="flex items-center justify-between rounded-lg border border-zinc-200 px-4 py-3 dark:border-zinc-800">
                                <span><span class="font-medium">{{ $name }}</span> <span class="text-zinc-500">· {{ $length }}</span></span>
                                <span class="font-semibold">{{ $price }}</span>
                            </div>
                        @endforeach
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
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand text-white">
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
            <p class="mx-auto mt-4 max-w-xl text-white/70">Book your next appointment, or put your business online today.</p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <a href="{{ route('explore') }}" class="rounded-xl bg-white px-5 py-3 text-sm font-semibold text-ink transition hover:bg-mist" wire:navigate>Start exploring</a>
                <a href="{{ $joinUrl }}" class="rounded-xl bg-brand px-5 py-3 text-sm font-semibold text-white transition hover:bg-brand-dark">List your business</a>
            </div>
        </div>
    </section>
</x-layouts.public>
