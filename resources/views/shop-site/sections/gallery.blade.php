@php($images = collect($section['settings']['images'])->map(fn ($img) => ['url' => \App\Support\ShopSite::imageUrl($img['path']), 'caption' => $img['caption']]))

<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16" x-data="{ open: null }" x-on:keydown.escape.window="open = null">
    <div class="mx-auto max-w-6xl px-4">
        <h2 class="site-heading text-center text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
        <div class="mt-10 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($images as $i => $img)
                <figure wire:key="gallery-{{ $i }}">
                    {{-- Named for screen readers even without a caption (the photo inside is then decorative). --}}
                    <button type="button" x-on:click="open = @js($img)" class="block w-full overflow-hidden rounded-(--site-radius)"
                        aria-label="{{ $img['caption'] ? 'Enlarge photo: '.$img['caption'] : 'Enlarge photo '.($i + 1).' of '.$images->count() }}">
                        <img src="{{ $img['url'] }}" alt="" loading="lazy" class="aspect-square w-full object-cover transition duration-300 hover:scale-105" />
                    </button>
                    @if ($img['caption'])
                        <figcaption class="mt-2 text-center text-sm text-(--site-muted)">{{ $img['caption'] }}</figcaption>
                    @endif
                </figure>
            @endforeach
        </div>
    </div>

    {{-- Simple lightbox --}}
    <div x-show="open" x-cloak x-transition.opacity x-on:click="open = null" role="dialog" aria-modal="true" aria-label="Photo" class="fixed inset-0 z-50 flex flex-col items-center justify-center gap-3 bg-black/90 p-4">
        <img :src="open?.url" :alt="open?.caption" class="max-h-[85vh] max-w-full rounded-(--site-radius)" />
        <p x-show="open?.caption" x-text="open?.caption" class="text-sm text-white/80"></p>
    </div>
</section>
