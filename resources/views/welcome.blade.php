<x-layouts.public :title="config('app.name').' – Book barbers & hair salons online'">
    {{-- Hero --}}
    <section class="relative overflow-hidden bg-zinc-900 text-white">
        <div class="absolute inset-0 opacity-20 [background:radial-gradient(circle_at_20%_20%,#a78bfa_0,transparent_40%),radial-gradient(circle_at_80%_60%,#38bdf8_0,transparent_40%)]"></div>
        <div class="relative mx-auto max-w-6xl px-4 py-20 sm:py-28">
            <h1 class="max-w-2xl text-4xl font-bold tracking-tight sm:text-5xl">Book your next cut in seconds.</h1>
            <p class="mt-4 max-w-xl text-lg text-zinc-300">Find barbers and hair salons near you, see real-time availability and book 24/7 – no phone calls needed.</p>

            <form action="{{ route('explore') }}" method="GET" class="mt-8 flex max-w-xl flex-col gap-2 sm:flex-row">
                <input name="q" placeholder="Shop name, town or postcode" class="flex-1 rounded-lg border-0 bg-white px-4 py-3 text-zinc-900 placeholder-zinc-500 focus:ring-2 focus:ring-violet-400" />
                <button class="rounded-lg bg-violet-500 px-6 py-3 font-semibold hover:bg-violet-400">Search</button>
            </form>
        </div>
    </section>

    @if ($featured->isNotEmpty())
        <section class="mx-auto max-w-6xl px-4 py-14">
            <h2 class="text-2xl font-semibold">Recently joined</h2>
            <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($featured as $shop)
                    @include('partials.shop-card', ['shop' => $shop])
                @endforeach
            </div>
        </section>
    @endif

    {{-- For business --}}
    <section id="for-business" class="border-t border-zinc-200 bg-white py-16 dark:border-zinc-800 dark:bg-zinc-950">
        <div class="mx-auto max-w-6xl px-4">
            <p class="text-sm font-semibold uppercase tracking-wide text-violet-500">For barbers & salons</p>
            <h2 class="mt-2 text-3xl font-bold">Everything you need to fill your chair</h2>

            <div class="mt-10 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([
                    ['calendar-days', 'Online booking 24/7', 'Your own branded website with live availability for every barber on the team.'],
                    ['banknotes', 'Deposits that stop no-shows', 'Take a fixed, percentage or full deposit by card with Stripe, paid straight to your account.'],
                    ['bell-alert', 'Automatic reminders', 'Confirmation and reminder emails go out automatically so clients turn up.'],
                    ['user-group', 'Team & rota', 'Individual working hours, holidays and the services each person offers.'],
                    ['users', 'Client records', 'Visit history, notes and contact details for every client.'],
                    ['device-phone-mobile', 'Works on any device', 'Manage the diary from the shop floor on your phone or tablet.'],
                ] as [$icon, $title, $text])
                    <div>
                        <div class="flex size-10 items-center justify-center rounded-lg bg-violet-100 text-violet-600 dark:bg-violet-500/10 dark:text-violet-400">
                            <flux:icon :name="$icon" class="size-5" />
                        </div>
                        <h3 class="mt-3 font-semibold">{{ $title }}</h3>
                        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $text }}</p>
                    </div>
                @endforeach
            </div>

            <div class="mt-10">
                <flux:button variant="primary" :href="auth()->check() ? route('shop.create') : route('register', ['type' => 'business'])">List your business free</flux:button>
            </div>
        </div>
    </section>
</x-layouts.public>
