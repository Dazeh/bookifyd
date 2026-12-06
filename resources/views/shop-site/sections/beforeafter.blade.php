{{-- Each pair: the "after" photo, with the "before" laid over it and clipped by a slider. --}}
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-6xl px-4">
        <h2 class="site-heading text-center text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
        <div class="mt-10 flex flex-wrap justify-center gap-8">
            @foreach ($section['settings']['items'] as $i => $pair)
                @continue(! $pair['before'] || ! $pair['after'])
                <figure x-data="{ at: 50 }" wire:key="pair-{{ $i }}" class="w-full max-w-sm">
                    <div class="relative aspect-[4/5] select-none overflow-hidden rounded-(--site-radius)">
                        <img src="{{ \App\Support\ShopSite::imageUrl($pair['after']) }}" alt="After{{ $pair['caption'] ? ': '.$pair['caption'] : '' }}" loading="lazy" class="absolute inset-0 size-full object-cover" />
                        <img src="{{ \App\Support\ShopSite::imageUrl($pair['before']) }}" alt="Before" loading="lazy" class="absolute inset-0 size-full object-cover"
                            x-bind:style="`clip-path: inset(0 ${100 - at}% 0 0)`" style="clip-path: inset(0 50% 0 0)" />
                        <div class="pointer-events-none absolute inset-y-0 w-0.5 bg-white shadow" x-bind:style="`left: ${at}%`" style="left: 50%">
                            <span class="absolute top-1/2 left-1/2 flex size-9 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-white text-zinc-900 shadow">
                                <flux:icon.arrows-right-left class="size-4" />
                            </span>
                        </div>
                        <span class="pointer-events-none absolute top-3 left-3 rounded-full bg-black/60 px-2 py-0.5 text-xs font-semibold text-white">Before</span>
                        <span class="pointer-events-none absolute top-3 right-3 rounded-full bg-black/60 px-2 py-0.5 text-xs font-semibold text-white">After</span>
                        <input type="range" min="0" max="100" x-model="at" aria-label="Slide to compare before and after"
                            class="absolute inset-0 size-full cursor-ew-resize opacity-0" />
                    </div>
                    @if ($pair['caption'])
                        <figcaption class="mt-3 text-center text-sm text-(--site-muted)">{{ $pair['caption'] }}</figcaption>
                    @endif
                </figure>
            @endforeach
        </div>
    </div>
</section>
