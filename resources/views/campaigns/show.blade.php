@php
    use App\Support\Money;

    $app = config('app.name');
    $area = $campaign->area;
    $textsForAll = config('platform.sms') === 'all';
    $joinUrl = auth()->check() ? route('shop.create') : route('register', ['type' => 'business']);
    $money = fn (int $minor) => Money::format($minor, $prices['currency'] ?? 'gbp');
    $cta = $prices && $trialDays ? "Start your $trialDays-day free trial" : 'Get started free';
    $siteAddress = config('booking.shop_domain') ? 'your-name.'.config('booking.shop_domain') : 'its own page on '.$app;

    $faq = [
        "Does $app work for businesses in $area?" => "Yes. Prices are in pounds, card deposits are paid in pounds straight into your own bank account through Stripe, and clients get reminders by email".($textsForAll ? ' and text' : '').'.',
        "How much does it cost?" => $prices
            ? 'One plan: '.$money($prices['base']).' a month, including '.$included.' '.Str::plural('team member', $included).', and '.$money($prices['extra']).' a month for each extra team member. No booking fees and no contract'.($trialDays ? ", and the first $trialDays days are free" : '').'.'
            : "$app is free for businesses while we're getting started. No card is needed to sign up.",
        'Do I need my own website?' => "No. You get a booking website at $siteAddress, with your services and prices, team, reviews, opening hours and a map. Clients book straight from it, or from your Instagram and Google profile.",
        'Can my clients from the Republic of Ireland book too?' => 'Yes. Anyone can book online, wherever they are. Deposits are taken in pounds, and their card handles the conversion.',
        'How long does it take to set up?' => 'Most businesses are taking bookings the same afternoon. You start with a ready-made menu of services and prices for your type of business, and change what you need to.',
    ];
@endphp

<x-layouts.public :full-title="$campaign->title()" :description="$campaign->description()" :canonical="$campaign->url()"
    :noindex="! $campaign->is_published" :schema="[\App\Support\StructuredData::faq($faq)]">

    @unless ($campaign->is_published)
        <div class="bg-amber-100 px-4 py-2 text-center text-sm font-medium text-amber-900">
            Draft: only admins can see this page. Publish it in Admin → Campaign pages.
        </div>
    @endunless

    {{-- ============================================================ Hero --}}
    <section class="relative isolate overflow-hidden bg-mist text-ink dark:bg-ink dark:text-white">
        <div class="absolute inset-0 -z-10 [background:radial-gradient(50rem_28rem_at_85%_10%,rgb(130_76_156/0.16),transparent),radial-gradient(36rem_24rem_at_0%_100%,rgb(130_76_156/0.10),transparent)] dark:[background:radial-gradient(50rem_28rem_at_85%_10%,rgb(130_76_156/0.35),transparent)]"></div>

        <div class="mx-auto max-w-4xl px-4 py-20 text-center sm:py-24">
            <p class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1 text-sm font-semibold text-brand shadow-sm dark:bg-white/10 dark:text-brand-light">
                <flux:icon.map-pin class="size-4" /> {{ $app }} in {{ $area }}
            </p>
            <h1 class="mt-5 text-4xl font-extrabold tracking-tight sm:text-6xl sm:leading-[1.05]">{{ $campaign->headline }}</h1>
            <p class="mx-auto mt-6 max-w-2xl text-lg text-ink/70 dark:text-white/70">{{ $campaign->intro }}</p>

            <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                <a href="{{ $joinUrl }}" class="rounded-xl bg-brand px-6 py-3.5 text-sm font-semibold text-white shadow-lg shadow-brand/25 transition hover:bg-brand-dark">{{ $cta }}</a>
                <a href="#pricing" class="rounded-xl border border-ink/15 bg-white px-6 py-3.5 text-sm font-semibold text-ink transition hover:border-brand/40 hover:text-brand dark:border-white/15 dark:bg-white/5 dark:text-white dark:hover:text-brand-light">See pricing</a>
            </div>

            <ul class="mt-8 flex flex-wrap justify-center gap-x-6 gap-y-2 text-sm text-ink/70 dark:text-white/70">
                @foreach (['Priced in pounds', 'No booking fees', 'No contract, cancel any time'] as $point)
                    <li class="flex items-center gap-1.5"><flux:icon.check class="size-4 text-brand dark:text-brand-light" /> {{ $point }}</li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- ============================================================ What you get --}}
    <section class="mx-auto max-w-6xl px-4 py-20">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold text-brand dark:text-brand-light">What you get</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight">Everything to fill your diary in {{ $area }}</h2>
        </div>
        <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ([
                ['globe-alt', 'Your own booking website', "Your services, prices, team, reviews and a map, at $siteAddress. Put the link in your Instagram bio and on Google."],
                ['clock', 'Bookings at any hour', 'Clients book themselves in at 11pm on a Sunday, so you are not answering messages between clients.'],
                ['credit-card', 'Deposits that stop no-shows', 'Take a deposit when they book, paid in pounds straight into your own bank account.'],
                ['bell-alert', 'Reminders sent for you', $textsForAll ? 'Email and text reminders the day before, so fewer people forget.' : 'Email reminders the day before, so fewer people forget.'],
                ['user-group', 'A diary for your whole team', 'Each person has their own hours and services. Everyone sees their day on their phone.'],
                ['star', 'Reviews that bring clients back', 'Clients are asked for a review after their visit, and reminded when they are due to rebook.'],
            ] as [$icon, $title, $text])
                <div class="rounded-2xl bg-white p-6 dark:bg-zinc-900">
                    <span class="flex size-11 items-center justify-center rounded-full bg-brand/10 text-brand dark:bg-brand/20 dark:text-brand-light">
                        <flux:icon :name="$icon" class="size-5" />
                    </span>
                    <h3 class="mt-5 font-semibold">{{ $title }}</h3>
                    <p class="mt-1.5 text-sm text-zinc-600 dark:text-zinc-400">{{ $text }}</p>
                </div>
            @endforeach
        </div>
    </section>

    {{-- ============================================================ The admin's own words --}}
    @if ($blocks = $campaign->bodyBlocks())
        <section class="border-y border-zinc-200 bg-white py-20 dark:border-zinc-800 dark:bg-zinc-950">
            <div class="mx-auto max-w-3xl space-y-5 px-4 text-lg leading-relaxed text-zinc-700 dark:text-zinc-300">
                @foreach ($blocks as [$kind, $text])
                    @if ($kind === 'heading')
                        <h2 class="pt-4 text-2xl font-bold tracking-tight text-zinc-900 first:pt-0 dark:text-white">{{ $text }}</h2>
                    @else
                        <p>{!! nl2br(e($text)) !!}</p>
                    @endif
                @endforeach
            </div>
        </section>
    @endif

    {{-- ============================================================ Local businesses --}}
    @if ($local->isNotEmpty())
        <section class="py-20">
            <div class="mx-auto max-w-6xl px-4">
                <p class="text-sm font-semibold text-brand dark:text-brand-light">Already on {{ $app }}</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight">Taking bookings in {{ $area }}</h2>
                <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($local as $shop)
                        @include('partials.shop-card', ['shop' => $shop])
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- ============================================================ Pricing --}}
    <section id="pricing" class="scroll-mt-16 border-t border-zinc-200 bg-white py-24 dark:border-zinc-800 dark:bg-zinc-950">
        <div class="mx-auto max-w-6xl px-4">
            <div class="mx-auto max-w-2xl text-center">
                <p class="text-sm font-semibold text-brand dark:text-brand-light">Pricing</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">One simple plan, in pounds</h2>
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
                <a href="{{ $joinUrl }}" class="mt-8 block rounded-xl bg-brand px-5 py-3 text-center text-sm font-semibold text-white transition hover:bg-brand-dark">{{ $cta }}</a>
                @if ($prices && $trialDays)
                    <p class="mt-3 text-center text-xs text-zinc-500">Cancel any time before the trial ends and you won't be charged.</p>
                @endif
            </div>
        </div>
    </section>

    {{-- ============================================================ FAQ --}}
    <section class="py-24">
        <div class="mx-auto max-w-3xl px-4">
            <h2 class="text-center text-3xl font-bold tracking-tight sm:text-4xl">Questions from {{ $area }} businesses</h2>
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
    <section class="px-4 pb-20">
        <div class="relative isolate mx-auto max-w-6xl overflow-hidden rounded-3xl bg-ink px-6 py-16 text-center text-white sm:px-16">
            <div class="absolute inset-0 -z-10 [background:radial-gradient(40rem_20rem_at_50%_120%,rgb(130_76_156/0.55),transparent)]"></div>
            <x-brand-logo class="mx-auto h-10 text-white sm:h-12" />
            <p class="mt-4 text-2xl font-semibold text-brand-light sm:text-3xl">Booked. Done.</p>
            <p class="mx-auto mt-4 max-w-xl text-white/70">Put your {{ $area }} business online today, and let clients book themselves in.</p>
            <div class="mt-8">
                <a href="{{ $joinUrl }}" class="inline-block rounded-xl bg-brand px-5 py-3 text-sm font-semibold text-white transition hover:bg-brand-dark">{{ $cta }}</a>
            </div>
        </div>
    </section>
</x-layouts.public>
