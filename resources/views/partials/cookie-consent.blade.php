{{--
    Google Tag Manager (with GA4), Bookifyd's own container: on the main site and its log in / sign up
    pages, and on shop websites (pass $shop; each visit is then tagged with the shop in the dataLayer).
    Never in the dashboard, admin or the website builder's preview.

    With GTM_ADVERTISING on, the same choice covers advertising cookies (the Meta Pixel), and a choice
    made before that was switched on is asked again.

    Nothing from Google loads until the visitor accepts. The choice is kept in this browser for
    12 months; "Cookie settings" in the footer (a cookie-settings event) asks again. Rejecting
    after accepting deletes the Google Analytics cookies and reloads to stop the tags.
--}}
@php($gtm = config('services.gtm.id'))
@php($ads = (bool) config('services.gtm.advertising'))
@php($shop = $shop ?? null)
@php($siteName = $shop ? $shop->name."'s booking site" : config('app.name'))
@if ($gtm && preg_match('/^GTM-[A-Z0-9]+$/', $gtm))
    <div x-data="{
            key: 'bookifyd-cookie-consent',
            open: false,
            init() {
                const choice = this.choice();
                if (choice === 'granted') this.load();
                this.open = ! choice;
            },
            choice() {
                try {
                    const saved = JSON.parse(localStorage.getItem(this.key));
                    if (! saved || Date.now() - saved.at >= 365 * 864e5) return null;
                    // Accepted before advertising was added: that consent didn't cover it, so ask again.
                    if (@js($ads) && saved.choice === 'granted' && ! saved.ads) return null;
                    return saved.choice;
                } catch { return null; }
            },
            choose(choice) {
                const wasLoaded = !! window.__bookifydGtm;
                localStorage.setItem(this.key, JSON.stringify({ choice, at: Date.now(), ads: @js($ads) }));
                this.open = false;
                if (choice === 'granted') return this.load();
                this.clearCookies();
                if (wasLoaded) location.reload();
            },
            load() {
                if (window.__bookifydGtm) return;
                window.__bookifydGtm = true;
                // wire:navigate swaps pages without reloading, so the tags would keep running, and GA4
                // keep counting page views, into the dashboard and admin (pages without this banner).
                // Once they're loaded, every move is a real page load: only pages with this banner load them again.
                document.addEventListener('livewire:navigate', (event) => {
                    event.preventDefault();
                    event.detail.history ? location.reload() : location.assign(event.detail.url);
                });
                window.dataLayer = window.dataLayer || [];
                window.gtag = function () { dataLayer.push(arguments); };
                const ads = @js($ads) ? 'granted' : 'denied';
                gtag('consent', 'default', { analytics_storage: 'granted', ad_storage: ads, ad_user_data: ads, ad_personalization: ads });
                @if ($shop)
                    dataLayer.push({ site_type: 'shop', shop_slug: @js($shop->slug), shop_id: {{ (int) $shop->id }} });
                @else
                    dataLayer.push({ site_type: 'main' });
                @endif
                dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
                const script = document.createElement('script');
                script.async = true;
                script.src = 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent('{{ $gtm }}');
                document.head.appendChild(script);
            },
            clearCookies() {
                const parts = location.hostname.split('.');
                const domains = ['', ...parts.map((_, i) => '.' + parts.slice(i).join('.')).slice(0, -1)];
                document.cookie.split(';').map((c) => c.split('=')[0].trim()).filter((name) => /^(_ga|_gid|_gat|_fbp|_fbc)/.test(name))
                    .forEach((name) => domains.forEach((domain) => {
                        document.cookie = name + '=; Max-Age=0; path=/' + (domain ? '; domain=' + domain : '');
                    }));
            },
        }"
        x-on:cookie-settings.window="open = true"
        x-show="open" x-cloak x-transition.opacity
        role="dialog" aria-label="Cookie choice"
        class="fixed inset-x-3 bottom-3 z-50 mx-auto max-w-lg rounded-2xl border border-zinc-200 bg-white p-5 text-zinc-700 shadow-2xl sm:bottom-5 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300">
        <p class="text-sm leading-6">
            @if ($shop)
                {{ $siteName }} is run by {{ config('app.name') }}.
            @endif
            @if ($ads)
                We'd like to use cookies from Google Analytics, to see how people find and use {{ $shop ? 'it' : config('app.name') }}, and from Meta
                (Facebook and Instagram), to measure and improve our adverts. They're only set if you accept.
            @else
                We'd like to use Google Analytics cookies to see how people find and use {{ $shop ? 'it' : config('app.name') }}, so we can improve it.
                They're only set if you accept.
            @endif
            <a href="{{ \App\Support\MainSite::route('privacy') }}#cookies" class="font-medium text-zinc-900 underline underline-offset-2 dark:text-white">More about cookies</a>
        </p>
        {{-- Equal buttons: rejecting is as easy as accepting. --}}
        <div class="mt-4 grid grid-cols-2 gap-2">
            <button type="button" x-on:click="choose('denied')" class="rounded-lg border border-zinc-300 px-4 py-2.5 text-sm font-semibold text-zinc-900 hover:bg-zinc-50 dark:border-zinc-600 dark:text-white dark:hover:bg-zinc-800">Reject</button>
            <button type="button" x-on:click="choose('granted')" class="rounded-lg border border-zinc-300 px-4 py-2.5 text-sm font-semibold text-zinc-900 hover:bg-zinc-50 dark:border-zinc-600 dark:text-white dark:hover:bg-zinc-800">Accept</button>
        </div>
    </div>
@endif
