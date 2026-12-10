@php
    use App\Support\Money;

    /*
     * "Bookifyd vs Setmore", for businesses comparing the two.
     *
     * Only say about Setmore what its own pricing page says (https://www.setmore.com/pricing), and say when
     * it was checked. If they change their plans, update $checked and the rows below. Don't claim Setmore
     * lacks something unless their page says so: list what we include instead.
     */
    $checked = 'December 2026';
    $app = config('app.name');
    $joinUrl = auth()->check() ? route('shop.create') : route('register', ['type' => 'business']);
    $currency = $prices['currency'] ?? 'gbp';
    $money = fn (int $minor) => Money::format($minor, $currency);
    $cta = $prices && $trialDays ? "Start your $trialDays-day free trial" : 'Get started free';

    $ourPrice = $prices
        ? $money($prices['base']).' a month, with '.$included.' '.Str::plural('team member', $included).' included. Each extra person is '.$money($prices['extra']).' a month.'
        : 'Free while we\'re getting started.';

    // [what, Bookifyd, Setmore]. Setmore's side is from its pricing page; "Pro" is its paid plan.
    $rows = array_values(array_filter([
        ['Price', $ourPrice, 'Free for up to 4 users. Pro is $5 per user a month billed yearly, or $12 billed monthly (US dollars).'],
        ['Plans', 'One plan with everything in it', 'Free and Pro, with some features only on Pro'],
        ['Your website', 'A full website you design yourself: your colours, photos, team, gallery, reviews, map and more, with booking built in', 'A booking page with a custom link, plus booking buttons and widgets for sites like Wix and WordPress'],
        ['Card deposits', 'Included', 'On Pro'],
        $textsForAll ? ['Text reminders', "Included: $textAllowance texts a month", 'On Pro: 500 text credits a month per Pro user'] : null,
        ['Calendar sync', 'Google, Apple and Outlook calendars', 'Two-way sync on Pro'],
        ['Review requests', 'Included, with reviews shown on your website', 'Google review requests on Pro'],
        ['Importing your clients', 'Free, from a CSV file, including past and upcoming appointments', 'Import and export contacts on both plans'],
        ['Free option', $prices && $trialDays ? "A $trialDays-day free trial with everything included" : 'Free while we\'re getting started', 'A free plan for up to 4 users'],
        ['Video appointments', 'Not offered: we\'re built for in-person appointments', 'On Pro'],
        ['Phone apps', 'Works in your phone\'s browser', 'iOS and Android apps'],
    ]));

    $builtIn = [
        ['globe-alt', 'A website, not just a booking page', 'Drag sections into place, pick a design, and get found on Google. Clients book without leaving your site.'],
        ['credit-card', 'Deposits or no-show fees', 'Take a deposit, or save a card when clients book and charge a fee only if they don\'t turn up or cancel late.'],
        ['gift', 'Gift vouchers', 'Sell vouchers on your website, paid straight to you. Clients use them online or in the shop.'],
        ['queue-list', 'A waitlist', 'When someone cancels, clients waiting for that day hear about it straight away.'],
        ['arrow-path', 'Clients coming back', 'Review requests after each visit, and a nudge when a client is due to book again.'],
        ['users', 'A diary for the whole team', 'Working hours, breaks and holidays for each person, and each person sees their own day.'],
    ];

    $faq = [
        "Can I move from Setmore to $app?" => "Yes. Export your contacts from Setmore as a CSV file and import them from your Clients page. It's free, and nobody gets an email about it. Upcoming appointments can come across too, so your diary is ready on day one.",
        "Is $app cheaper than Setmore?" => 'It depends on your team. Setmore has a free plan for up to 4 users, but deposits, text reminders and two-way calendar sync are on its paid Pro plan, which is charged per user. '.$app.' is one price with all of that included'.($prices ? ' ('.$money($prices['base']).' a month for '.$included.' '.Str::plural('team member', $included).')' : '').'.',
        "Do I need my own website to use $app?" => "No. You get one: a website at your own $app address, with booking built in. If you already have a site, you can link to it from there.",
        "Does $app take a cut of my bookings?" => $platformFee > 0
            ? "We take ".rtrim(rtrim(number_format($platformFee, 2), '0'), '.')."% of online payments. There are no other booking fees."
            : 'No. There are no booking fees, and deposits go straight into your own Stripe account. Stripe charges its usual card fee.',
    ];
@endphp

<x-layouts.public noindex="noindex, nofollow, noarchive, noai, noimageai" :full-title="$app.' vs Setmore – online booking compared'"
    :description="'Comparing '.$app.' and Setmore for salons, barbers and beauty businesses: price, your own website, deposits, text reminders and more.'"
    :schema="[\App\Support\StructuredData::faq($faq)]">

    {{-- ============================================================ Intro --}}
    <section class="relative isolate overflow-hidden bg-mist text-ink dark:bg-ink dark:text-white">
        <div class="absolute inset-0 -z-10 [background:radial-gradient(50rem_28rem_at_85%_10%,rgb(130_76_156/0.16),transparent)] dark:[background:radial-gradient(50rem_28rem_at_85%_10%,rgb(130_76_156/0.35),transparent)]"></div>
        <div class="mx-auto max-w-4xl px-4 py-20 text-center sm:py-24">
            <p class="text-sm font-semibold text-brand dark:text-brand-light">Compare</p>
            <h1 class="mt-3 text-4xl font-extrabold tracking-tight sm:text-6xl sm:leading-[1.05]">{{ $app }} vs Setmore</h1>
            <p class="mx-auto mt-6 max-w-2xl text-lg text-ink/70 dark:text-white/70">
                Setmore is a scheduling tool for all kinds of businesses. {{ $app }} is made for salons, barbers and beauty businesses,
                with your own website, deposits and reminders in one plan.
            </p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <a href="{{ $joinUrl }}" class="rounded-xl bg-brand px-5 py-3 text-sm font-semibold text-white shadow-lg shadow-brand/25 transition hover:bg-brand-dark">{{ $cta }}</a>
                <a href="{{ route('pricing') }}" class="rounded-xl border border-ink/15 px-5 py-3 text-sm font-semibold transition hover:border-brand/50 hover:text-brand dark:border-white/20 dark:hover:text-brand-light">See pricing</a>
            </div>
        </div>
    </section>

    {{-- ============================================================ Side by side --}}
    <section class="mx-auto max-w-6xl px-4 py-20">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold text-brand dark:text-brand-light">Side by side</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">How they compare</h2>
        </div>

        <div class="mt-10 overflow-x-auto rounded-2xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <table class="w-full min-w-[40rem] text-left text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 dark:border-zinc-800">
                        <th scope="col" class="w-1/5 px-5 py-4"><span class="sr-only">Feature</span></th>
                        <th scope="col" class="w-2/5 bg-brand/5 px-5 py-4 text-base font-semibold text-brand dark:bg-brand/15 dark:text-brand-light">{{ $app }}</th>
                        <th scope="col" class="w-2/5 px-5 py-4 text-base font-semibold">Setmore</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @foreach ($rows as [$what, $ours, $theirs])
                        <tr>
                            <th scope="row" class="px-5 py-4 align-top font-medium">{{ $what }}</th>
                            <td class="bg-brand/5 px-5 py-4 align-top dark:bg-brand/15">{{ $ours }}</td>
                            <td class="px-5 py-4 align-top text-zinc-600 dark:text-zinc-400">{{ $theirs }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-4 text-xs text-zinc-500">
            Setmore details are from <a href="https://www.setmore.com/pricing" target="_blank" rel="noopener nofollow" class="underline hover:text-zinc-700 dark:hover:text-zinc-300">setmore.com/pricing</a>,
            checked {{ $checked }}. Plans and prices change, so check their site for the latest.
        </p>
    </section>

    {{-- ============================================================ Built in --}}
    <section class="border-y border-zinc-200 bg-white py-20 dark:border-zinc-800 dark:bg-zinc-950">
        <div class="mx-auto max-w-6xl px-4">
            <div class="max-w-2xl">
                <p class="text-sm font-semibold text-brand dark:text-brand-light">Made for appointments in person</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">Built into {{ $app }}, on every plan</h2>
            </div>
            <div class="mt-12 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($builtIn as [$icon, $title, $text])
                    <div class="rounded-2xl bg-mist p-6 dark:bg-zinc-900">
                        <flux:icon :name="$icon" class="size-6 text-brand dark:text-brand-light" />
                        <h3 class="mt-4 font-semibold">{{ $title }}</h3>
                        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ============================================================ Fair's fair --}}
    <section class="mx-auto max-w-6xl px-4 py-20">
        <div class="grid gap-10 lg:grid-cols-2">
            <div>
                <p class="text-sm font-semibold text-brand dark:text-brand-light">Choosing</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">Which one suits you?</h2>
                <p class="mt-4 text-zinc-600 dark:text-zinc-400">Both take online bookings well. The difference is what comes with them.</p>
            </div>
            <div class="space-y-6">
                <div class="rounded-2xl border border-brand/30 bg-brand/5 p-6 dark:bg-brand/15">
                    <h3 class="font-semibold">{{ $app }} is a good fit if…</h3>
                    <ul class="mt-3 space-y-2 text-sm text-zinc-700 dark:text-zinc-300">
                        @foreach (['You run a salon, barbers, or beauty or wellness business', 'You want a proper website, not just a booking link', 'You want deposits, no-show fees and reminders without upgrading', 'You\'d rather pay one simple price'] as $point)
                            <li class="flex gap-2.5"><flux:icon.check class="mt-0.5 size-4 shrink-0 text-brand dark:text-brand-light" /> {{ $point }}</li>
                        @endforeach
                    </ul>
                </div>
                <div class="rounded-2xl border border-zinc-200 p-6 dark:border-zinc-800">
                    <h3 class="font-semibold">Setmore may suit you better if…</h3>
                    <ul class="mt-3 space-y-2 text-sm text-zinc-600 dark:text-zinc-400">
                        @foreach (['A free plan for up to 4 people covers what you need', 'You hold video appointments', 'You want dedicated phone apps', 'You run a type of business we\'re not built for'] as $point)
                            <li class="flex gap-2.5"><flux:icon.minus class="mt-0.5 size-4 shrink-0 text-zinc-400" /> {{ $point }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </section>

    {{-- ============================================================ FAQ --}}
    <section class="border-t border-zinc-200 py-24 dark:border-zinc-800">
        <div class="mx-auto max-w-3xl px-4">
            <h2 class="text-center text-3xl font-bold tracking-tight sm:text-4xl">Questions</h2>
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
    <section class="px-4 pb-16">
        <div class="relative isolate mx-auto max-w-6xl overflow-hidden rounded-3xl bg-ink px-6 py-16 text-center text-white sm:px-16">
            <div class="absolute inset-0 -z-10 [background:radial-gradient(40rem_20rem_at_50%_120%,rgb(130_76_156/0.55),transparent)]"></div>
            <x-brand-logo class="mx-auto h-10 text-white sm:h-12" />
            <p class="mt-4 text-2xl font-semibold text-brand-light sm:text-3xl">Booked. Done.</p>
            <p class="mx-auto mt-4 max-w-xl text-white/70">Bring your clients across for free, and take your first online booking today.</p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <a href="{{ $joinUrl }}" class="rounded-xl bg-brand px-5 py-3 text-sm font-semibold text-white transition hover:bg-brand-dark">{{ $cta }}</a>
                <a href="{{ route('contact') }}" class="rounded-xl bg-white px-5 py-3 text-sm font-semibold text-ink transition hover:bg-mist" wire:navigate>Ask a question</a>
            </div>
        </div>
        <p class="mx-auto mt-6 max-w-6xl text-center text-xs text-zinc-500">Setmore is a trademark of its owner. {{ $app }} isn't connected to or endorsed by Setmore.</p>
    </section>
</x-layouts.public>
