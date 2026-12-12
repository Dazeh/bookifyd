@php
    $layout = $site->setting($section, 'layout');
    $image = \App\Support\ShopSite::imageUrl($section['settings']['image'] ?? null);
    $heading = $site->setting($section, 'heading');
    $subheading = $site->setting($section, 'subheading');
    $button = $site->setting($section, 'button');
    $alt = $section['settings']['image_alt'] ?? '';
    $focus = \App\Support\ShopSite::focusPosition($section);
    $centred = ($section['settings']['align'] ?? 'left') === 'center';   // full-width photo only
    // The small line above the heading: the owner's own words, or their type of business and town. They can hide it.
    $eyebrow = ($section['settings']['eyebrow_show'] ?? true)
        ? (trim((string) ($section['settings']['eyebrow'] ?? '')) ?: $shop->typeName('Barbershop').($shop->city ? ' · '.$shop->city : ''))
        : null;
    // "Next free: today, 14:30" beside the button, if the owner has turned it on and something's free soon.
    $nextFree = ($section['settings']['next_free'] ?? false) ? app(\App\Services\AvailabilityService::class)->nextFreeLabel($shop) : null;
    $chip = 'inline-flex items-center gap-2 rounded-(--site-radius) px-4 py-3 text-sm font-medium';
@endphp

@if ($layout === 'split')
    <section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h)">
        <div class="mx-auto grid max-w-6xl items-center gap-10 px-4 py-16 md:grid-cols-2 md:py-24">
            <div>
                @if ($eyebrow)
                    <p class="text-sm font-medium uppercase tracking-widest text-(--site-muted)">{{ $eyebrow }}</p>
                @endif
                <h1 class="site-heading mt-3 text-4xl font-bold sm:text-5xl">{{ $heading }}</h1>
                @if ($subheading)
                    <p class="mt-4 text-lg text-(--site-muted)">{{ $subheading }}</p>
                @endif
                <div class="mt-8 flex flex-wrap items-center gap-4">
                    <a href="#services" class="rounded-(--site-radius) bg-(--btn) px-5 py-3 text-sm font-semibold text-(--btn-fg) hover:opacity-90">{{ $button }}</a>
                    @if ($nextFree)
                        <a href="#services" class="{{ $chip }} border border-(--site-border) bg-(--site-surface) hover:border-(--brand)"><span class="size-2 rounded-full bg-green-500"></span> Next free: {{ $nextFree }}</a>
                    @endif
                    @if ($section['settings']['directions'] && ($directions = $site->directionsUrl()))
                        <a href="{{ $directions }}" target="_blank" rel="noopener" class="text-sm font-semibold underline-offset-4 hover:underline">Get directions</a>
                    @endif
                </div>
            </div>
            @if ($image)
                <img src="{{ $image }}" alt="{{ $alt }}" style="object-position: {{ $focus }}" class="aspect-[4/3] w-full rounded-(--site-radius) object-cover" />
            @else
                <div class="flex aspect-[4/3] w-full items-center justify-center rounded-(--site-radius) bg-(--brand) text-(--brand-fg) [--site-heading:currentColor]">
                    @if ($shop->logoUrl())
                        <img src="{{ $shop->logoUrl() }}" alt="" class="size-32 rounded-(--site-radius) object-cover" />
                    @else
                        <span class="site-heading text-6xl font-bold">{{ $shop->initials() }}</span>
                    @endif
                </div>
            @endif
        </div>
    </section>
@elseif ($layout === 'centered')
    <section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h)">
        <div class="mx-auto max-w-3xl px-4 py-24 text-center sm:py-32">
            @if ($eyebrow)
                <p class="text-sm font-medium uppercase tracking-widest text-(--site-muted)">{{ $eyebrow }}</p>
            @endif
            <h1 class="site-heading mt-4 text-5xl font-bold sm:text-6xl">{{ $heading }}</h1>
            @if ($subheading)
                <p class="mx-auto mt-5 max-w-xl text-lg text-(--site-muted)">{{ $subheading }}</p>
            @endif
            <div class="mt-10 flex flex-wrap items-center justify-center gap-3">
                <a href="#services" class="inline-block rounded-(--site-radius) bg-(--btn) px-6 py-3 text-sm font-semibold text-(--btn-fg) hover:opacity-90">{{ $button }}</a>
                @if ($nextFree)
                    <a href="#services" class="{{ $chip }} border border-(--site-border) bg-(--site-surface) hover:border-(--brand)"><span class="size-2 rounded-full bg-green-500"></span> Next free: {{ $nextFree }}</a>
                @endif
            </div>
        </div>
    </section>
@else
    <section id="{{ $anchor }}" class="relative isolate scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) overflow-hidden bg-zinc-900 text-white [--site-heading:currentColor]">
        @if ($image)
            <img src="{{ $image }}" alt="{{ $alt }}" style="object-position: {{ $focus }}" class="absolute inset-0 -z-10 size-full object-cover" />
            <div class="absolute inset-0 -z-10 bg-linear-to-t from-black/85 via-black/55 to-black/30"></div>
        @else
            <div class="absolute inset-0 -z-10 bg-(--brand)"></div>
            <div class="absolute inset-0 -z-10 bg-linear-to-br from-black/40 via-black/55 to-black/80"></div>
        @endif

        <div @class(['mx-auto max-w-6xl px-4 py-24 sm:py-32', 'text-center' => $centred])>
            @if ($eyebrow)
                <p class="text-sm font-medium uppercase tracking-widest text-white/70">{{ $eyebrow }}</p>
            @endif
            <h1 @class(['site-heading mt-3 max-w-3xl text-4xl font-bold sm:text-6xl', 'mx-auto' => $centred])>{{ $heading }}</h1>
            @if ($subheading)
                <p @class(['mt-4 max-w-2xl text-lg text-white/80 sm:text-xl', 'mx-auto' => $centred])>{{ $subheading }}</p>
            @endif
            <div @class(['mt-8 flex flex-wrap gap-3', 'justify-center' => $centred])>
                <a href="#services" class="rounded-(--site-radius) bg-white px-5 py-3 text-sm font-semibold text-zinc-900 shadow-sm hover:bg-zinc-100">{{ $button }}</a>
                @if ($nextFree)
                    <a href="#services" class="{{ $chip }} border border-white/20 bg-white/10 text-white backdrop-blur hover:bg-white/15"><span class="size-2 rounded-full bg-green-400"></span> Next free: {{ $nextFree }}</a>
                @endif
                @if ($section['settings']['directions'] && ($directions = $site->directionsUrl()))
                    <a href="{{ $directions }}" target="_blank" rel="noopener" class="rounded-(--site-radius) px-5 py-3 text-sm font-semibold text-white ring-1 ring-white/40 hover:bg-white/10">Get directions</a>
                @endif
            </div>
        </div>
    </section>
@endif
