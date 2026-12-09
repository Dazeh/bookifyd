@php
    use App\Support\Money;

    $app = config('app.name');
    $joinUrl = auth()->check() ? route('shop.create') : route('register', ['type' => 'business']);
    $currency = $prices['currency'] ?? 'gbp';
    $money = fn (int $minor) => Money::format($minor, $currency);
    $cta = $prices && $trialDays ? "Start your $trialDays-day free trial" : 'Get started free';
    $siteAddress = config('booking.shop_domain') ? 'your-name.'.config('booking.shop_domain') : 'its own page on '.$app;
    $feeText = $platformFee > 0
        ? rtrim(rtrim(number_format($platformFee, 2), '0'), '.')."% of each online deposit, taken when it's paid"
        : 'Nothing. Deposits go straight to you';

    $included_features = [
        'Your website' => [
            "A booking website at $siteAddress",
            'A choice of designs, your colours, photos and logo',
            'Sections you drag into place: services, team, gallery, reviews, map and more',
            'Found on Google, with your own title and description',
        ],
        'Bookings' => [
            'Unlimited bookings and clients',
            'Live availability for everyone on your team',
            'Clients can cancel online, up to the notice you set',
            'A waitlist that tells clients when a slot opens up',
        ],
        'Payments' => [
            'Card deposits: a fixed amount, a percentage or the full price',
            'Paid straight into your own bank account through Stripe',
            "Ask everyone for a deposit, or only clients who've missed before",
        ],
        'Your diary and team' => [
            'A calendar for the whole team, on your phone or computer',
            'Working hours, breaks and holidays for each person',
            'Sync with Google, Apple or Outlook calendars',
            'Each person sees their own day',
        ],
        'Keeping clients coming back' => [
            $textsForAll ? "Email and text reminders ($textAllowance texts a month included)" : 'Email confirmations and reminders',
            'Review requests after each visit, shown on your site',
            'Rebooking nudges when a client is due back',
            'Client records, notes and visit history',
            'Insights: bookings, takings and your busiest times',
        ],
    ];

    $faq = array_filter([
        'Is there a contract?' => 'No. You pay month to month and can cancel any time from your billing page. Your plan runs to the end of the month you have paid for.',
        'How does the free trial work?' => $prices && $trialDays
            ? "You get $trialDays days free with everything included. We take your card when you start, but you're not charged until the trial ends, and you can cancel before then and pay nothing."
            : null,
        'What counts as a team member?' => 'Anyone clients can book with. Colleagues who only help run the diary, like a receptionist, can be added without being bookable.',
        'What if my team grows?' => $prices
            ? 'Add team members whenever you like. Each extra person is '.$money($prices['extra']).' a month, and you only pay for the part of the month they were on your team.'
            : null,
        'Do you take a cut of my bookings?' => $platformFee > 0
            ? "We take $feeText. There are no other booking fees."
            : 'No. There are no booking fees and we take nothing from your deposits. Stripe charges its usual card processing fee on deposits.',
        'Can I bring my clients and bookings with me?' => 'Yes. Export them from your old system (or a spreadsheet) as a CSV file and import them from your Clients page. Upcoming appointments land in your calendar, past ones build up each client\'s history, and nobody gets an email about it. There\'s no charge for importing.',
        'Do my clients pay anything?' => 'No. Booking is free for clients. If you ask for a deposit, it comes off the price of their appointment.',
    ]);
@endphp

<x-layouts.public :full-title="'Pricing – '.$app.' online booking'"
    :description="$prices
        ? 'One simple plan: '.$money($prices['base']).' a month for online booking, your own website, card deposits and reminders. No booking fees, no contract'.($trialDays ? ', and '.$trialDays.' days free' : '').'.'
        : $app.' is free for businesses while we get started. Online booking, your own website, card deposits and reminders.'"
    :schema="[\App\Support\StructuredData::faq($faq)]">

    {{-- ============================================================ Plan --}}
    <section class="relative isolate overflow-hidden bg-mist text-ink dark:bg-ink dark:text-white">
        <div class="absolute inset-0 -z-10 [background:radial-gradient(50rem_28rem_at_85%_10%,rgb(130_76_156/0.16),transparent),radial-gradient(36rem_24rem_at_0%_100%,rgb(130_76_156/0.10),transparent)] dark:[background:radial-gradient(50rem_28rem_at_85%_10%,rgb(130_76_156/0.35),transparent)]"></div>

        <div class="mx-auto grid max-w-6xl items-center gap-12 px-4 py-20 sm:py-24 lg:grid-cols-[1fr_28rem]">
            <div>
                <p class="text-sm font-semibold text-brand dark:text-brand-light">Pricing</p>
                <h1 class="mt-3 text-4xl font-extrabold tracking-tight sm:text-6xl sm:leading-[1.05]">One plan.<br><span class="text-brand dark:text-brand-light">Everything included.</span></h1>
                <p class="mt-6 max-w-xl text-lg text-ink/70 dark:text-white/70">
                    Pay for the team you have, and nothing for the bookings you take. No contract, no setup fee, no add-ons to unlock.
                </p>
                <ul class="mt-8 flex flex-wrap gap-x-6 gap-y-2 text-sm text-ink/70 dark:text-white/70">
                    @foreach (['No booking fees', 'No contract', 'Cancel any time'] as $point)
                        <li class="flex items-center gap-1.5"><flux:icon.check class="size-4 text-brand dark:text-brand-light" /> {{ $point }}</li>
                    @endforeach
                </ul>
            </div>

            {{-- The plan, with a calculator for the size of their team --}}
            <div class="rounded-3xl bg-white p-8 text-ink shadow-2xl shadow-brand/20 sm:p-10 dark:shadow-black/50"
                @if ($prices)
                    x-data="{
                        team: {{ $included }},
                        base: {{ (int) $prices['base'] }},
                        extra: {{ (int) $prices['extra'] }},
                        included: {{ $included }},
                        format(minor) {
                            return new Intl.NumberFormat('en-GB', { style: 'currency', currency: '{{ strtoupper($currency) }}', minimumFractionDigits: minor % 100 ? 2 : 0 }).format(minor / 100)
                        },
                        get extras() { return Math.max(0, this.team - this.included) },
                        get total() { return this.base + this.extras * this.extra },
                    }"
                @endif>
                @if ($prices)
                    <div class="text-sm font-semibold text-brand">The {{ $app }} plan</div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span class="text-5xl font-bold tracking-tight tabular-nums" x-text="format(total)">{{ $money($prices['base']) }}</span>
                        <span class="text-ink/50">/ month</span>
                    </div>
                    <p class="mt-2 text-sm text-ink/60">
                        {{ $money($prices['base']) }} a month includes {{ $included }} {{ Str::plural('team member', $included) }}. Each extra team member is {{ $money($prices['extra']) }} a month.
                    </p>

                    <div class="mt-8 rounded-2xl bg-mist p-5">
                        <div class="flex items-center justify-between gap-4">
                            <label for="team-size" class="text-sm font-semibold">How many people take bookings?</label>
                            <span class="text-2xl font-bold tabular-nums" x-text="team">{{ $included }}</span>
                        </div>
                        <input id="team-size" type="range" min="1" max="15" step="1" value="{{ $included }}" x-model.number="team" class="mt-4 w-full accent-brand" />
                        <div class="mt-3 space-y-1 text-sm text-ink/70">
                            <div class="flex justify-between"><span>Plan, with {{ $included }} {{ Str::plural('team member', $included) }}</span><span class="tabular-nums">{{ $money($prices['base']) }}</span></div>
                            <div class="flex justify-between" x-show="extras > 0" x-cloak>
                                <span x-text="extras + ' extra ' + (extras === 1 ? 'team member' : 'team members') + ' × {{ $money($prices['extra']) }}'"></span>
                                <span class="tabular-nums" x-text="format(extras * extra)"></span>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="text-sm font-semibold text-brand">The {{ $app }} plan</div>
                    <div class="mt-3 text-5xl font-bold tracking-tight">Free</div>
                    <p class="mt-2 text-sm text-ink/60">Free while we're getting started. No card needed.</p>
                @endif

                <a href="{{ $joinUrl }}" class="mt-8 block rounded-xl bg-brand px-5 py-3.5 text-center text-sm font-semibold text-white shadow-lg shadow-brand/25 transition hover:bg-brand-dark">{{ $cta }}</a>
                @if ($prices && $trialDays)
                    <p class="mt-3 text-center text-xs text-ink/50">Cancel any time before the trial ends and you won't be charged.</p>
                @endif
            </div>
        </div>
    </section>

    {{-- ============================================================ Everything included --}}
    <section class="mx-auto max-w-6xl px-4 py-20">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold text-brand dark:text-brand-light">What you get</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">Everything, on every plan</h2>
            <p class="mt-4 text-zinc-600 dark:text-zinc-400">There's one plan, so there's nothing to upgrade to. Every business gets all of it from day one.</p>
        </div>
        <div class="mt-12 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($included_features as $group => $items)
                <div class="rounded-2xl bg-white p-6 dark:bg-zinc-900">
                    <h3 class="font-semibold">{{ $group }}</h3>
                    <ul class="mt-4 space-y-2.5 text-sm text-zinc-600 dark:text-zinc-400">
                        @foreach ($items as $item)
                            <li class="flex gap-2.5"><flux:icon.check class="mt-0.5 size-4 shrink-0 text-brand dark:text-brand-light" /> <span>{{ $item }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
            <div class="flex flex-col justify-between rounded-2xl bg-ink p-6 text-white">
                <div>
                    <h3 class="font-semibold">Help when you need it</h3>
                    <p class="mt-3 text-sm text-white/70">Real people, not a chatbot. Ask us anything while you set up, and we'll help you get your first bookings in.</p>
                </div>
                <a href="{{ route('contact') }}" class="mt-6 inline-flex items-center gap-1.5 text-sm font-semibold text-brand-light hover:text-white" wire:navigate>
                    Talk to us <flux:icon.arrow-right class="size-4" />
                </a>
            </div>
        </div>
    </section>

    {{-- ============================================================ The small print --}}
    <section class="border-y border-zinc-200 bg-white py-20 dark:border-zinc-800 dark:bg-zinc-950">
        <div class="mx-auto max-w-6xl px-4">
            <div class="max-w-2xl">
                <p class="text-sm font-semibold text-brand dark:text-brand-light">No surprises</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">What it costs, and what it doesn't</h2>
            </div>
            <dl class="mt-10 divide-y divide-zinc-200 rounded-2xl border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-800">
                @foreach (array_filter([
                    ['Booking fees', 'None, however many bookings you take'],
                    ['Our cut of your deposits', $feeText],
                    ['Card processing on deposits', "Stripe's standard fee, paid by your business, as with any card payment"],
                    ['Setup', 'Free. Your website and starter menu are ready in minutes'],
                    $textsForAll ? ['Text reminders', "$textAllowance a month included. After that, reminders go by email"] : null,
                    ['Clients', 'Free to book, always'],
                ]) as [$label, $value])
                    <div class="grid gap-1 px-6 py-4 sm:grid-cols-[16rem_1fr] sm:gap-6">
                        <dt class="font-medium">{{ $label }}</dt>
                        <dd class="text-zinc-600 dark:text-zinc-400">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>

    {{-- ============================================================ FAQ --}}
    <section class="py-24">
        <div class="mx-auto max-w-3xl px-4">
            <h2 class="text-center text-3xl font-bold tracking-tight sm:text-4xl">Questions about pricing</h2>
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
            <p class="mx-auto mt-4 max-w-xl text-white/70">Set up in an afternoon, and let clients book themselves in.</p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <a href="{{ $joinUrl }}" class="rounded-xl bg-brand px-5 py-3 text-sm font-semibold text-white transition hover:bg-brand-dark">{{ $cta }}</a>
                <a href="{{ route('contact') }}" class="rounded-xl bg-white px-5 py-3 text-sm font-semibold text-ink transition hover:bg-mist" wire:navigate>Ask a question</a>
            </div>
        </div>
    </section>
</x-layouts.public>
