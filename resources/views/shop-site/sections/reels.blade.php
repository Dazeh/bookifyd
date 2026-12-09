{{-- Instagram / TikTok reels. Nothing loads from them until the visitor presses play (they set cookies). --}}
@php($reels = \App\Support\ShopSite::reels($section))
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-5xl px-4">
        @if ($heading = $site->setting($section, 'heading'))
            <h2 class="site-heading mb-8 text-center text-3xl font-bold">{{ $heading }}</h2>
        @endif
        <div @class([
            'mx-auto grid gap-5',
            'max-w-sm' => count($reels) === 1,
            'max-w-2xl sm:grid-cols-2' => count($reels) === 2 || count($reels) === 4,
            'max-w-5xl sm:grid-cols-2 lg:grid-cols-3' => count($reels) === 3 || count($reels) > 4,
        ])>
            @foreach ($reels as $i => $reel)
                @php($name = $reel['platform'] === 'tiktok' ? 'TikTok' : 'Instagram')
                <div wire:key="reel-{{ $section['id'] }}-{{ $i }}" x-data="{ on: false }" class="mx-auto w-full max-w-sm">
                    <template x-if="on">
                        @if ($reel['platform'] === 'instagram')
                            {{-- Instagram's embed reports its height (see instagramEmbedHeights in app.js). --}}
                            <iframe src="{{ $reel['src'] }}" title="{{ $name }} video" data-instagram-embed
                                class="block w-full overflow-hidden rounded-(--site-radius) border border-(--site-border) bg-white" style="height: 640px"
                                scrolling="no" allowtransparency="true" allow="encrypted-media; fullscreen; picture-in-picture; clipboard-write" allowfullscreen></iframe>
                        @else
                            <div class="aspect-[9/16] overflow-hidden rounded-(--site-radius) bg-black">
                                <iframe src="{{ $reel['src'] }}" title="{{ $name }} video" class="size-full"
                                    allow="encrypted-media; fullscreen; picture-in-picture; autoplay" allowfullscreen></iframe>
                            </div>
                        @endif
                    </template>
                    <button type="button" x-show="! on" x-on:click="on = true"
                        class="group relative flex aspect-[9/16] w-full flex-col items-center justify-center gap-4 overflow-hidden rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6 text-center"
                        aria-label="Play {{ $name }} video {{ $i + 1 }}">
                        <span @class([
                            'absolute inset-0 opacity-15 transition group-hover:opacity-25',
                            'bg-[linear-gradient(135deg,#feda75,#fa7e1e,#d62976,#962fbf,#4f5bd5)]' => $reel['platform'] === 'instagram',
                            'bg-[linear-gradient(135deg,#25f4ee,#000000,#fe2c55)]' => $reel['platform'] === 'tiktok',
                        ])></span>
                        <span class="relative flex size-16 items-center justify-center rounded-full bg-(--btn) text-(--btn-fg) shadow-lg transition group-hover:scale-105">
                            <svg class="ml-1 size-7" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l10.6-6.86a1 1 0 0 0 0-1.7L9.52 4.29A1 1 0 0 0 8 5.14z"/></svg>
                        </span>
                        <span class="relative text-sm font-semibold">{{ $name }} {{ $reel['platform'] === 'instagram' ? 'reel' : 'video' }}</span>
                        <span class="relative text-xs text-(--site-muted)">Tap to play. {{ $name }} may set cookies once it loads.</span>
                    </button>
                    <a href="{{ $reel['link'] }}" target="_blank" rel="noopener nofollow" class="mt-2 block text-center text-xs text-(--site-muted) hover:underline">Open in {{ $name }}</a>
                </div>
            @endforeach
        </div>
    </div>
</section>
