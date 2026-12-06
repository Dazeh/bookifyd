<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-4xl px-4">
        @if ($heading = $site->setting($section, 'heading'))
            <h2 class="site-heading mb-8 text-center text-3xl font-bold">{{ $heading }}</h2>
        @endif
        <div class="aspect-video overflow-hidden rounded-(--site-radius) bg-black">
            <iframe src="{{ \App\Support\ShopSite::videoEmbedUrl($section['settings']['url']) }}" title="{{ $heading ?: 'Video' }}" loading="lazy"
                class="size-full" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen
                referrerpolicy="strict-origin-when-cross-origin"></iframe>
        </div>
    </div>
</section>
