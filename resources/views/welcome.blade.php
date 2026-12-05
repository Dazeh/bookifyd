@php
    use App\Support\Money;

    $app = config('app.name');
    $joinUrl = auth()->check() ? route('shop.create') : route('register', ['type' => 'business']);
    $money = fn (int $minor) => Money::format($minor, $prices['currency'] ?? 'gbp');
@endphp

<x-layouts.public :title="$app.' – Book barbers & hair salons online'">

    {{-- ============================================================ Hero --}}
    <section class="relative isolate overflow-hidden bg-zinc-950 text-white">
        {{-- Soft glow and a faint grid --}}
        <div class="absolute inset-0 -z-10 [background:radial-gradient(60rem_30rem_at_15%_-10%,rgb(139_92_246/0.35),transparent),radial-gradient(40rem_30rem_at_95%_40%,rgb(56_189_248/0.18),transparent)]"></div>
        <div class="absolute inset-0 -z-10 opacity-[0.07] [background-image:linear-gradient(white_1px,transparent_1px),linear-gradient(90deg,white_1px,transparent_1px)] [background-size:48px_48px] [mask-image:radial-gradient(ellipse_at_center,black,transparent_75%)]"></div>

        <div class="mx-auto grid max-w-6xl grid-cols-1 items-center gap-14 px-4 py-20 sm:py-24 lg:grid-cols-[1.1fr_0.9fr] lg:py-28">
            <div class="min-w-0">
                <span class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-3 py-1 text-xs font-medium text-zinc-300">
                    <span class="size-1.5 rounded-full bg-emerald-400"></span> Barbers · Hair · Nails · Beauty
                </span>

                <h1 class="mt-6 text-4xl font-semibold tracking-tight sm:text-6xl sm:leading-[1.05]">
                    Your next look,<br>
                    <span class="bg-gradient-to-r from-violet-300 via-fuchsia-300 to-sky-300 bg-clip-text text-transparent">booked in seconds.</span>
                </h1>
                <p class="mt-6 max-w-xl text-lg text-zinc-300">
                    Find barbers, hair and nail salons near you, see the times they actually have free, and book any hour of the day. No phone calls, no waiting.
                </p>

                <form action="{{ route('explore') }}" method="GET" class="mt-8 flex max-w-xl items-center gap-2 rounded-2xl bg-white p-2 shadow-2xl shadow-violet-950/40">
                    <flux:icon.magnifying-glass class="ml-2 size-5 shrink-0 text-zinc-400" />
                    <label for="home-search" class="sr-only">Search</label>
                    <input id="home-search" name="q" placeholder="Salon, town, postcode or treatment"
                        class="min-w-0 flex-1 border-0 bg-transparent px-1 py-2.5 text-zinc-900 placeholder-zinc-500 focus:outline-none focus:ring-0" />
                    <button class="rounded-xl bg-violet-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-violet-500">Search</button>
                </form>

                {{-- One line: tight enough to fit beside the search on desktop; scrolls sideways on phones. --}}
                <div class="mt-4 flex items-center gap-1.5 overflow-x-auto text-[13px] whitespace-nowrap text-zinc-400 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    <span class="mr-0.5 shrink-0">Browse:</span>
                    @foreach (\App\Models\Shop::BUSINESS_TYPE_PLURALS as $value => $label)
                        <a href="{{ route('explore', ['type' => $value]) }}" class="shrink-0 rounded-full bg-white/10 px-2.5 py-1 text-zinc-200 transition hover:bg-white/20 hover:text-white" wire:navigate>{{ $label }}</a>
                    @endforeach
                </div>

                @if ($cities->isNotEmpty())
                    <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-zinc-400">
                        <span>Popular:</span>
                        @foreach ($cities as $city)
                            <a href="{{ route('explore', ['q' => $city]) }}" class="rounded-full border border-white/10 px-3 py-1 text-zinc-300 transition hover:border-white/30 hover:text-white" wire:navigate>{{ $city }}</a>
                        @endforeach
                    </div>
                @endif

                <a href="#for-business" class="group mt-10 inline-flex items-center gap-2 text-sm font-medium text-zinc-300 hover:text-white">
                    Run a barbershop or salon? Get your own booking website
                    <flux:icon.arrow-right class="size-4 transition group-hover:translate-x-0.5" />
                </a>
            </div>

            {{-- A picture of booking, built from the real look of the booking steps --}}
            <div class="relative mx-auto w-full max-w-sm lg:max-w-none" aria-hidden="true">
                <div class="relative rounded-3xl border border-white/10 bg-white p-5 text-zinc-900 shadow-2xl shadow-black/50 lg:rotate-1">
                    <div class="flex items-center gap-3">
                        <div class="flex size-10 items-center justify-center rounded-xl bg-zinc-900 text-sm font-bold text-white">SF</div>
                        <div>
                            <div class="font-semibold">Sharp Fade Barbers</div>
                            <div class="text-xs text-zinc-500">Choose a time</div>
                        </div>
                    </div>

                    <div class="mt-4 flex items-center justify-between rounded-xl bg-zinc-50 px-3 py-2.5 text-sm">
                        <span><span class="font-medium">Skin fade</span> <span class="text-zinc-500">· 30 min</span></span>
                        <span class="font-semibold">£20</span>
                    </div>

                    <div class="mt-4 grid grid-cols-5 gap-1.5 text-center text-xs">
                        @foreach (['Mon' => 6, 'Tue' => 7, 'Wed' => 8, 'Thu' => 9, 'Fri' => 10] as $day => $date)
                            <div @class(['rounded-lg py-2', 'bg-zinc-900 text-white' => $date === 8, 'bg-zinc-100 text-zinc-600' => $date !== 8])>
                                <div class="opacity-70">{{ $day }}</div>
                                <div class="text-sm font-semibold">{{ $date }}</div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-3 grid grid-cols-3 gap-1.5 text-sm">
                        @foreach (['09:30', '10:00', '10:30', '11:15', '13:00', '14:45'] as $time)
                            <div @class(['rounded-lg border py-2 text-center font-medium',
                                'border-violet-600 bg-violet-600 text-white' => $time === '10:30',
                                'border-zinc-200 text-zinc-700' => $time !== '10:30'])>{{ $time }}</div>
                        @endforeach
                    </div>

                    <div class="mt-4 rounded-xl bg-zinc-900 py-3 text-center text-sm font-semibold text-white">Confirm booking</div>
                </div>

                <div class="absolute -bottom-6 -left-4 flex items-center gap-3 rounded-2xl border border-zinc-200 bg-white px-4 py-3 text-zinc-900 shadow-xl sm:-left-10 lg:-rotate-2">
                    <span class="flex size-8 items-center justify-center rounded-full bg-emerald-100 text-emerald-600"><flux:icon.check class="size-4" /></span>
                    <span class="text-sm"><span class="block font-semibold">You're booked in!</span><span class="text-zinc-500">Wed 8 Jan, 10:30</span></span>
                </div>
            </div>
        </div>
    </section>

    {{-- ============================================================ How it works --}}
    <section class="mx-auto max-w-6xl px-4 py-20">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold text-violet-600 dark:text-violet-400">How it works</p>
            <h2 class="mt-2 text-3xl font-semibold tracking-tight">Booked in three taps</h2>
        </div>

        <div class="mt-10 grid gap-6 md:grid-cols-3">
            @foreach ([
                ['magnifying-glass', 'Find your salon', 'Search by name, town or treatment and see each shop’s services, prices and team.'],
                ['clock', 'Pick a time that suits', 'Live availability for everyone on the team, so the time you choose is really free.'],
                ['check-badge', 'You’re booked', 'Instant confirmation by email, a reminder before you go, and easy changes online.'],
            ] as $i => [$icon, $title, $text])
                <div class="relative rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="flex items-center justify-between">
                        <span class="flex size-11 items-center justify-center rounded-xl bg-violet-100 text-violet-600 dark:bg-violet-500/10 dark:text-violet-400">
                            <flux:icon :name="$icon" class="size-5" />
                        </span>
                        <span class="text-4xl font-semibold text-zinc-100 dark:text-zinc-800">{{ $i + 1 }}</span>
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
                        <p class="text-sm font-semibold text-violet-600 dark:text-violet-400">New on {{ $app }}</p>
                        <h2 class="mt-2 text-3xl font-semibold tracking-tight">Recently joined</h2>
                    </div>
                    <a href="{{ route('explore') }}" class="group inline-flex items-center gap-1.5 text-sm font-medium hover:text-violet-600 dark:hover:text-violet-400" wire:navigate>
                        Browse all salons <flux:icon.arrow-right class="size-4 transition group-hover:translate-x-0.5" />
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
                    <p class="text-sm font-semibold text-violet-600 dark:text-violet-400">For barbers & salons</p>
                    <h2 class="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Everything you need to fill your chair</h2>
                    <p class="mt-4 text-lg text-zinc-600 dark:text-zinc-400">
                        Your own booking website, a diary for the whole team and deposits that stop no-shows. Set up in an afternoon, no tech skills needed.
                    </p>
                    <ul class="mt-8 space-y-3 text-sm">
                        @foreach ([
                            'A website with your name on it, from a choice of designs',
                            'Clients book themselves in, day or night',
                            'Deposits paid straight to your own bank account',
                            'Reminders sent for you, so fewer no-shows',
                        ] as $point)
                            <li class="flex gap-3">
                                <flux:icon.check-circle class="size-5 shrink-0 text-violet-600 dark:text-violet-400" />
                                <span>{{ $point }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-10 flex flex-wrap items-center gap-4">
                        <flux:button variant="primary" :href="$joinUrl">{{ $prices && $trialDays ? "Start your $trialDays-day free trial" : 'List your business' }}</flux:button>
                        <a href="#pricing" class="text-sm font-medium hover:text-violet-600 dark:hover:text-violet-400">See pricing</a>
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
                    ['bell-alert', 'Automatic reminders', 'Confirmation and reminder emails go out on their own, so clients turn up.'],
                    ['user-group', 'Team & rota', 'Working hours, holidays and the services each person offers.'],
                    ['users', 'Client records', 'Visit history, notes and contact details for every client.'],
                ] as [$icon, $title, $text])
                    <div class="flex gap-4">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-zinc-900 text-white dark:bg-white dark:text-zinc-900">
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
                <p class="text-sm font-semibold text-violet-600 dark:text-violet-400">Pricing</p>
                <h2 class="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">One simple plan</h2>
                <p class="mt-4 text-zinc-600 dark:text-zinc-400">Everything included. Pay for the team you have, and nothing for the bookings you take.</p>
            </div>

            <div class="mx-auto mt-12 max-w-lg rounded-3xl border border-zinc-200 bg-zinc-50 p-8 dark:border-zinc-800 dark:bg-zinc-900 sm:p-10">
                @if ($prices)
                    <div class="flex items-baseline gap-2">
                        <span class="text-5xl font-semibold tracking-tight">{{ $money($prices['base']) }}</span>
                        <span class="text-zinc-500">/ month</span>
                    </div>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                        Includes {{ $included }} {{ Str::plural('team member', $included) }}. Each extra team member is {{ $money($prices['extra']) }} a month.
                    </p>
                @else
                    <div class="text-5xl font-semibold tracking-tight">Free</div>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Free while we're getting started. No card needed.</p>
                @endif

                <ul class="mt-8 space-y-3 text-sm">
                    @foreach ([
                        'Your own booking website and designs',
                        'Unlimited bookings and clients',
                        'Card deposits paid straight to you',
                        'Email confirmations and reminders',
                        'Diary, team rota and client records',
                    ] as $item)
                        <li class="flex gap-3"><flux:icon.check class="size-5 shrink-0 text-violet-600 dark:text-violet-400" /> {{ $item }}</li>
                    @endforeach
                </ul>

                <a href="{{ $joinUrl }}" class="mt-10 block rounded-xl bg-violet-600 px-5 py-3 text-center text-sm font-semibold text-white transition hover:bg-violet-500">
                    {{ $prices && $trialDays ? "Start your $trialDays-day free trial" : 'Get started' }}
                </a>
                @if ($prices && $trialDays)
                    <p class="mt-3 text-center text-xs text-zinc-500">Cancel any time before the trial ends and you won't be charged.</p>
                @endif
            </div>
        </div>
    </section>

    {{-- ============================================================ Closing --}}
    <section class="px-4 py-20">
        <div class="relative isolate mx-auto max-w-6xl overflow-hidden rounded-3xl bg-zinc-950 px-6 py-16 text-center text-white sm:px-16">
            <div class="absolute inset-0 -z-10 [background:radial-gradient(40rem_20rem_at_50%_120%,rgb(139_92_246/0.45),transparent)]"></div>
            <h2 class="text-3xl font-semibold tracking-tight sm:text-4xl">Ready when you are</h2>
            <p class="mx-auto mt-4 max-w-xl text-zinc-300">Book your next appointment, or put your shop online today.</p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <a href="{{ route('explore') }}" class="rounded-xl bg-white px-5 py-3 text-sm font-semibold text-zinc-900 transition hover:bg-zinc-200" wire:navigate>Find a salon</a>
                <a href="{{ $joinUrl }}" class="rounded-xl border border-white/20 px-5 py-3 text-sm font-semibold transition hover:bg-white/10">List your business</a>
            </div>
        </div>
    </section>
</x-layouts.public>
