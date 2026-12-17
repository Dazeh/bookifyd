{{-- Logos of the brands the shop uses. The caption is the brand's name, for screen readers and Google. --}}
@php($mono = (bool) ($section['settings']['mono'] ?? true))
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-12">
    <div class="mx-auto max-w-6xl px-4">
        <h2 class="site-heading text-center text-2xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
        <ul class="mt-8 flex flex-wrap items-center justify-center gap-x-10 gap-y-6">
            @foreach ($section['settings']['images'] as $logo)
                <li>
                    <img src="{{ \App\Support\ShopSite::imageUrl($logo['path']) }}" alt="{{ $logo['caption'] ?: 'Brand logo' }}" title="{{ $logo['caption'] }}" loading="lazy"
                        @class(['h-10 w-auto max-w-36 object-contain sm:h-12', 'opacity-70 grayscale transition hover:opacity-100 hover:grayscale-0' => $mono]) />
                </li>
            @endforeach
        </ul>
    </div>
</section>
