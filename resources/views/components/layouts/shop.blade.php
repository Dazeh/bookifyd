{{-- indexed: the shop's website itself (its home and service pages), for search engines. Its other pages
     (a client's booking, logging in, leaving a review) are kept out of search. --}}
{{-- canonical, description and structured (extra JSON-LD items) let a page of its own (a service, a post) describe itself. --}}
@props(['shop', 'site', 'preview' => false, 'title' => null, 'service' => null, 'indexed' => false, 'canonical' => null, 'description' => null, 'structured' => []])

@php
    /** @var \App\Models\Shop $shop */
    /** @var \App\Support\ShopSite $site */
    /** @var ?\App\Models\Service $service */
    $socials = $shop->socialLinks();
    $template = $site->templateConfig();
    // In the builder's preview, links must keep showing the draft.
    $home = $preview ? $shop->previewUrl() : $shop->bookingUrl();
    $shopImage = $site->shareImageUrl();
    // Without a picture of their own, links to the shop still show a preview: the platform's.
    $shareImage = $shopImage ?? \App\Support\MainSite::url('images/share.png');
    $description = $description ?? ($service
        ? ($service->description ?: 'Book '.$service->name.' at '.$shop->name.($shop->city ? ' in '.$shop->city : '').' online. '
            .$service->formattedDuration().', '.$service->formattedPrice().'.')
        : $site->pageDescription());
    $description = \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', $description)), 300);
    // A service's booking link points search engines at the service's own page.
    $canonical = $canonical ?? ($service ? $shop->servicePageUrl($service) : $shop->bookingUrl());
    $pageTitle = $title ?? $site->pageTitle();
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['scroll-smooth', 'dark' => $site->isDark()])>
    <head>
        @include('partials.head', ['fullTitle' => $title ?? $site->pageTitle(), 'appearance' => false, 'dark' => $site->isDark(), 'ownFavicon' => (bool) $shop->logoUrl()])
        @foreach ($site->fontUrls() as $fontUrl)
            <link href="{{ $fontUrl }}" rel="stylesheet" />
        @endforeach

        <meta name="description" content="{{ $description }}" />
        <meta property="og:type" content="website" />
        <meta property="og:site_name" content="{{ $shop->name }}" />
        <meta property="og:title" content="{{ $pageTitle }}" />
        <meta property="og:description" content="{{ $description }}" />
        <meta property="og:url" content="{{ $canonical }}" />
        <meta property="og:image" content="{{ $shareImage }}" />
        @unless ($shopImage)
            <meta property="og:image:width" content="1200" />
            <meta property="og:image:height" content="630" />
        @endunless
        <meta name="twitter:card" content="summary_large_image" />
        <meta name="twitter:title" content="{{ $pageTitle }}" />
        <meta name="twitter:description" content="{{ $description }}" />
        <meta name="twitter:image" content="{{ $shareImage }}" />
        @if ($indexed && ! $preview)
            <link rel="canonical" href="{{ $canonical }}" />
            {!! \App\Support\StructuredData::tags([\App\Support\StructuredData::shop($shop, $site->pageDescription(), $shopImage), ...$structured]) !!}
        @endif
        @if ($favicon = $site->faviconUrl())
            <link rel="icon" href="{{ $favicon }}" />
            <link rel="apple-touch-icon" href="{{ $favicon }}" />
        @endif
        @if ($preview || ! $indexed)
            <meta name="robots" content="noindex" />
        @endif
        {{-- Add to Home Screen: the shop's own app, opening on its booking page. --}}
        @if (! $preview && $shop->is_published && config('booking.shop_domain'))
            <link rel="manifest" href="{{ route('shop.manifest', ['shop' => $shop->slug]) }}" />
            <meta name="theme-color" content="{{ $site->brandColor }}" />
            <meta name="apple-mobile-web-app-title" content="{{ mb_strimwidth($shop->name, 0, 14, '…') }}" />
            @unless ($site->faviconUrl())
                <link rel="apple-touch-icon" href="{{ route('shop.app-icon', ['shop' => $shop->slug, 'size' => 192]) }}" />
            @endunless
        @endif
    </head>

    {{-- The template and brand colour arrive as CSS variables; see App\Support\ShopSite::cssVariables(). --}}
    <body class="shop-site template-{{ $site->template }} flex min-h-screen flex-col bg-(--site-bg) text-(--site-text) antialiased"
        style="{{ $site->cssVariables() }}">

        @unless ($shop->is_published || $preview)
            <div class="bg-amber-100 px-4 py-2 text-center text-sm text-amber-900">
                Preview – this site isn't public yet. Make it live from the <a class="underline" href="{{ \App\Support\MainSite::route('dashboard.website') }}">website builder</a>.
            </div>
        @endunless

        @php($navLinks = $site->navLinks())
        <header class="sticky top-0 z-30 border-b border-(--site-border) bg-(--site-bg)" x-data="{ menu: false }"
            x-on:keydown.escape.window="menu = false" x-on:click.outside="menu = false">
            <div class="mx-auto flex h-(--site-header-h-sm) max-w-6xl items-center gap-3 px-4 sm:h-(--site-header-h) sm:gap-4">
                {{-- Logo size and whether the name shows are set in the website builder (Style). --}}
                {{-- From tablets up, never narrower than the logo (a wide wordmark would spill over the links); the name truncates instead. On phones the logo shrinks to fit. --}}
                <a href="{{ $home }}" @class(['flex min-w-0 items-center gap-3', 'sm:shrink-0' => ! $site->showsNameInHeader()]) @unless ($site->showsNameInHeader()) aria-label="{{ $shop->name }}" @endunless>
                    @if (! $shop->logoUrl())
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-(--site-radius) bg-(--brand) text-sm font-bold text-(--brand-fg)">{{ $shop->initials() }}</span>
                    @elseif ($site->logoIsBadge())
                        <img src="{{ $shop->logoUrl() }}" alt="" class="size-9 shrink-0 rounded-(--site-radius) object-cover" />
                    @else
                        <img src="{{ $shop->logoUrl() }}" alt="" class="h-(--site-logo-h-sm) w-auto min-w-0 max-w-[40vw] object-contain object-left sm:h-(--site-logo-h) sm:max-w-xs sm:shrink-0" />
                    @endif
                    @if ($site->showsNameInHeader())
                        <span class="site-heading truncate text-base font-semibold sm:text-lg">{{ $shop->name }}</span>
                    @endif
                </a>

                {{-- The links fit beside the logo on wide screens; narrower ones get the menu button instead. --}}
                <nav class="ml-4 hidden items-center gap-5 text-sm font-medium text-(--site-muted) lg:flex">
                    @foreach ($navLinks as $anchor => $label)
                        <a href="{{ $home }}#{{ $anchor }}" class="whitespace-nowrap hover:text-(--site-text)">{{ $label }}</a>
                    @endforeach
                </nav>

                <div class="ml-auto flex shrink-0 items-center gap-3 sm:gap-4">
                    @unless ($preview)
                        @auth
                            <a href="{{ $shop->myBookingsUrl() }}" aria-label="My bookings" class="flex items-center gap-1.5 whitespace-nowrap text-sm font-medium text-(--site-muted) hover:text-(--site-text)">
                                <flux:icon.user-circle class="size-5" /> <span class="max-sm:hidden">My bookings</span>
                            </a>
                        @else
                            <a href="{{ $shop->loginUrl() }}" aria-label="Log in" class="flex items-center gap-1.5 whitespace-nowrap text-sm font-medium text-(--site-muted) hover:text-(--site-text)">
                                <flux:icon.user-circle class="size-5 sm:hidden" /> <span class="max-sm:hidden">Log in</span>
                            </a>
                        @endauth
                    @endunless
                    @if ($shop->phone)
                        <a href="tel:{{ $shop->phone }}" class="hidden items-center gap-1.5 whitespace-nowrap text-sm font-medium text-(--site-muted) hover:text-(--site-text) xl:flex">
                            <flux:icon.phone class="size-4" /> {{ $shop->phone }}
                        </a>
                    @endif
                    @if ($site->header['book_button'])
                        <a href="{{ $home }}#services" class="whitespace-nowrap rounded-(--site-radius) bg-(--btn) px-3 py-2 text-sm font-semibold text-(--btn-fg) hover:opacity-90 sm:px-4">Book now</a>
                    @endif
                    @if ($navLinks || $shop->phone)
                        <button type="button" class="-mr-1 rounded-(--site-radius) p-1.5 text-(--site-muted) hover:text-(--site-text) lg:hidden"
                            x-on:click="menu = ! menu" x-bind:aria-expanded="menu" aria-controls="site-menu" aria-label="Menu">
                            <flux:icon.bars-3 class="size-6" x-show="! menu" />
                            <flux:icon.x-mark class="size-6" x-show="menu" x-cloak />
                        </button>
                    @endif
                </div>
            </div>

            {{-- The menu on phones and tablets: the page's sections, and the phone number. --}}
            <nav id="site-menu" x-show="menu" x-cloak x-transition.opacity.duration.150ms x-on:click="if ($event.target.closest('a')) menu = false"
                class="border-t border-(--site-border) bg-(--site-bg) lg:hidden">
                <div class="mx-auto flex max-w-6xl flex-col px-4 py-2 text-base font-medium">
                    @foreach ($navLinks as $anchor => $label)
                        <a href="{{ $home }}#{{ $anchor }}" class="border-b border-(--site-border) py-3 last:border-0 hover:text-(--btn)">{{ $label }}</a>
                    @endforeach
                    @if ($shop->phone)
                        <a href="tel:{{ $shop->phone }}" class="flex items-center gap-2 py-3 text-(--site-muted) hover:text-(--site-text)">
                            <flux:icon.phone class="size-4" /> {{ $shop->phone }}
                        </a>
                    @endif
                </div>
            </nav>
        </header>

        <main class="flex-1">
            {{ $slot }}
        </main>

        <footer class="border-t border-(--site-border) bg-(--site-alt)">
            <div class="mx-auto grid max-w-6xl gap-10 px-4 py-12 sm:grid-cols-2">
                <div>
                    <div class="site-heading text-lg font-semibold">{{ $shop->name }}</div>
                    @if ($shop->tagline)
                        <p class="mt-1 text-sm text-(--site-muted)">{{ $shop->tagline }}</p>
                    @endif
                    <ul class="mt-4 space-y-2 text-sm">
                        @if ($shop->fullAddress())
                            <li class="flex gap-2"><flux:icon.map-pin class="mt-0.5 size-4 shrink-0 text-(--site-muted)" /> <a href="{{ $shop->mapsUrl() }}" target="_blank" rel="noopener" class="hover:underline">{{ $shop->fullAddress() }}</a></li>
                        @endif
                        @if ($shop->phone)
                            <li class="flex gap-2"><flux:icon.phone class="mt-0.5 size-4 shrink-0 text-(--site-muted)" /> <a href="tel:{{ $shop->phone }}" class="hover:underline">{{ $shop->phone }}</a></li>
                        @endif
                        @if ($shop->email)
                            <li class="flex gap-2"><flux:icon.envelope class="mt-0.5 size-4 shrink-0 text-(--site-muted)" /> <a href="mailto:{{ $shop->email }}" class="hover:underline">{{ $shop->email }}</a></li>
                        @endif
                    </ul>
                </div>

                <div>
                    <div class="text-sm font-semibold uppercase tracking-wide text-(--site-muted)">Book with us</div>
                    <p class="mt-4 text-sm">Pick a service, choose your time and you're booked in.</p>
                    <a href="{{ $home }}#services" class="mt-4 inline-block rounded-(--site-radius) bg-(--btn) px-4 py-2 text-sm font-semibold text-(--btn-fg) hover:opacity-90">Book an appointment</a>

                    @if ($socials)
                        <div class="-ml-2 mt-5 flex gap-1">
                            @foreach ($socials as $label => $url)
                                <a href="{{ $url }}" target="_blank" rel="noopener" title="{{ $label }}" aria-label="{{ $shop->name }} on {{ $label }}"
                                    class="flex size-10 items-center justify-center rounded-full text-(--site-muted) transition hover:bg-(--site-border) hover:text-(--site-text)">
                                    <x-social-icon :name="$label" class="size-5" />
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <div class="border-t border-(--site-border)">
                <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-5 text-xs text-(--site-muted)">
                    <span>&copy; {{ date('Y') }} {{ $shop->name }}</span>
                    <span class="flex flex-wrap items-center gap-4">
                        <a href="{{ $shop->myBookingsUrl() }}" class="hover:text-(--site-text)">My bookings</a>
                        <a href="{{ \App\Support\MainSite::route('privacy') }}" class="hover:text-(--site-text)">Privacy</a>
                        <a href="{{ \App\Support\MainSite::route('terms') }}" class="hover:text-(--site-text)">Terms</a>
                        <a href="{{ \App\Support\MainSite::route('shop.report', $shop) }}" rel="nofollow" class="hover:text-(--site-text)">Report</a>
                        @if (config('services.gtm.id') && ! $preview)
                            <button type="button" x-data x-on:click="$dispatch('cookie-settings')" class="hover:text-(--site-text)">Cookie settings</button>
                        @endif
                        <a href="{{ \App\Support\MainSite::url() }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 hover:text-(--site-text)">
                            Powered by <x-brand-logo mono class="h-3.5" />
                        </a>
                    </span>
                </div>
            </div>
        </footer>

        @unless ($preview)
            @include('partials.cookie-consent', ['shop' => $shop])
            @include('partials.impersonation-bar')
        @endunless
        @fluxScripts
        @if ($preview)
            @include('shop-site.preview-bridge')
        @endif
    </body>
</html>
