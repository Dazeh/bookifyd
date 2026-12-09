{{-- Instagram / TikTok reels. Nothing loads from them until the visitor presses play (they set cookies). --}}
@php($reels = \App\Support\ShopSite::reels($section, $shop))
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
                @php($image = $reel['cover'] ?? $reel['poster'])
                <div wire:key="reel-{{ $section['id'] }}-{{ $i }}" x-data="{ on: false }" class="mx-auto w-full max-w-sm">
                    <template x-if="on">
                        @if ($reel['video'])
                            {{-- From the shop's connected Instagram: our own player, playing straight away. --}}
                            <div class="aspect-[9/16] overflow-hidden rounded-(--site-radius) bg-black">
                                <video src="{{ $reel['video'] }}" @if ($image) poster="{{ $image }}" @endif class="size-full object-cover"
                                    controls autoplay playsinline preload="auto" x-init="$el.play().catch(() => {})"></video>
                            </div>
                        @elseif ($reel['platform'] === 'instagram')
                            {{-- Instagram's embed reports its height (see the MEASURE listener in app.js); the frame is
                                 clipped to just the video: its header (account, "View profile") and footer (likes,
                                 comments, "View more on Instagram") are cut off. "Open in Instagram" below credits it. --}}
                            <div data-instagram-crop class="overflow-hidden rounded-(--site-radius) bg-black" style="height: 540px">
                                <iframe src="{{ $reel['src'] }}" title="{{ $name }} video" data-instagram-embed
                                    class="block w-full" style="height: 760px; margin-top: -54px"
                                    scrolling="no" allowtransparency="true" allow="encrypted-media; fullscreen; picture-in-picture; clipboard-write" allowfullscreen></iframe>
                            </div>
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
                        @if ($image)
                            <img src="{{ $image }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover transition duration-300 group-hover:scale-105" />
                            <span class="absolute inset-0 bg-gradient-to-t from-black/70 via-black/10 to-black/20"></span>
                        @else
                            <span @class([
                                'absolute inset-0 opacity-15 transition group-hover:opacity-25',
                                'bg-[linear-gradient(135deg,#feda75,#fa7e1e,#d62976,#962fbf,#4f5bd5)]' => $reel['platform'] === 'instagram',
                                'bg-[linear-gradient(135deg,#25f4ee,#000000,#fe2c55)]' => $reel['platform'] === 'tiktok',
                            ])></span>
                        @endif
                        <span class="relative flex size-16 items-center justify-center rounded-full bg-(--btn) text-(--btn-fg) shadow-lg transition group-hover:scale-105">
                            <svg class="ml-1 size-7" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l10.6-6.86a1 1 0 0 0 0-1.7L9.52 4.29A1 1 0 0 0 8 5.14z"/></svg>
                        </span>
                        <span @class(['absolute inset-x-0 bottom-0 p-5 text-white' => $image, 'relative' => ! $image])>
                            <span class="block text-sm font-semibold">{{ $name }} {{ $reel['platform'] === 'instagram' ? 'reel' : 'video' }}</span>
                            @if ($reel['video'])
                                <span @class(['mt-1 block text-xs', 'text-white/80' => $image, 'text-(--site-muted)' => ! $image])>Tap to play</span>
                            @else
                                <span @class(['mt-1 block text-xs', 'text-white/80' => $image, 'text-(--site-muted)' => ! $image])>Tap to play. {{ $name }} may set cookies once it loads.</span>
                            @endif
                        </span>
                    </button>
                    <a href="{{ $reel['link'] }}" target="_blank" rel="noopener nofollow" class="mt-2 block text-center text-xs text-(--site-muted) hover:underline">Open in {{ $name }}</a>
                </div>
            @endforeach
        </div>
    </div>
</section>
