{{-- Page not found: on brand, with a way back (search, home, contact). --}}
<x-layouts.public :full-title="'Page not found – '.config('app.name')" noindex>
    <section class="relative isolate overflow-hidden bg-mist text-ink dark:bg-ink dark:text-white">
        <div class="absolute inset-0 -z-10 [background:radial-gradient(40rem_24rem_at_80%_0%,rgb(130_76_156/0.16),transparent)] dark:[background:radial-gradient(40rem_24rem_at_80%_0%,rgb(130_76_156/0.35),transparent)]"></div>

        <div class="mx-auto flex max-w-3xl flex-col items-center px-4 py-20 text-center sm:py-28">
            {{-- The logo's four rows, with one gone missing --}}
            <svg class="h-20 w-auto text-brand dark:text-brand-light" viewBox="0 0 140 100" fill="currentColor" aria-hidden="true">
                <circle cx="8" cy="10" r="7" /><rect x="22" y="3" width="80" height="14" rx="7" />
                <circle cx="20" cy="37" r="7" /><rect x="34" y="30" width="96" height="14" rx="7" />
                <g opacity="0.25"><circle cx="8" cy="63" r="6" fill="none" stroke="currentColor" stroke-width="2" stroke-dasharray="3 3" /><rect x="23" y="57" width="78" height="12" rx="6" fill="none" stroke="currentColor" stroke-width="2" stroke-dasharray="5 4" /></g>
                <circle cx="20" cy="90" r="7" /><rect x="34" y="83" width="96" height="14" rx="7" />
            </svg>

            <p class="mt-8 text-sm font-semibold tracking-wide text-brand uppercase dark:text-brand-light">Error 404</p>
            <h1 class="mt-3 text-4xl font-extrabold tracking-tight sm:text-5xl">This page isn't booked in.</h1>
            <p class="mt-4 max-w-xl text-lg text-ink/70 dark:text-white/70">
                The link may be old, or the page may have moved. Try searching for a salon, or head back home.
            </p>

            <form action="{{ \App\Support\MainSite::route('explore') }}" method="GET" class="mt-8 flex w-full max-w-lg items-center gap-2 rounded-2xl border border-ink/10 bg-white p-2 shadow-xl shadow-brand/10 dark:border-white/10">
                <flux:icon.magnifying-glass class="ml-2 size-5 shrink-0 text-ink/40" />
                <label for="nf-search" class="sr-only">Search</label>
                <input id="nf-search" name="q" placeholder="Salon, town or treatment"
                    class="min-w-0 flex-1 border-0 bg-transparent px-1 py-2.5 text-ink placeholder-ink/50 focus:outline-none focus:ring-0" />
                <button class="rounded-xl bg-brand px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-dark">Search</button>
            </form>

            <div class="mt-8 flex flex-wrap justify-center gap-3 text-sm font-semibold">
                <a href="{{ \App\Support\MainSite::url() }}" class="rounded-xl bg-ink px-5 py-3 text-white transition hover:bg-ink/90 dark:bg-white dark:text-ink dark:hover:bg-mist">Go to the homepage</a>
                @auth
                    <a href="{{ \App\Support\MainSite::route('my-bookings') }}" class="rounded-xl border border-ink/15 px-5 py-3 transition hover:border-brand/50 hover:text-brand dark:border-white/20 dark:hover:text-brand-light">My bookings</a>
                @endauth
                <a href="{{ \App\Support\MainSite::route('contact') }}" class="rounded-xl border border-ink/15 px-5 py-3 transition hover:border-brand/50 hover:text-brand dark:border-white/20 dark:hover:text-brand-light">Contact us</a>
            </div>
        </div>
    </section>
</x-layouts.public>
