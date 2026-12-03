@php($images = array_map(fn ($p) => \App\Support\ShopSite::imageUrl($p), $section['settings']['images']))

<section id="{{ $anchor }}" class="scroll-mt-16 py-16" x-data="{ open: null }" x-on:keydown.escape.window="open = null">
    <div class="mx-auto max-w-6xl px-4">
        <h2 class="site-heading text-center text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
        <div class="mt-10 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($images as $i => $url)
                <button type="button" x-on:click="open = @js($url)" class="overflow-hidden rounded-(--site-radius)" wire:key="gallery-{{ $i }}">
                    <img src="{{ $url }}" alt="" loading="lazy" class="aspect-square w-full object-cover transition duration-300 hover:scale-105" />
                </button>
            @endforeach
        </div>
    </div>

    {{-- Simple lightbox --}}
    <div x-show="open" x-cloak x-transition.opacity x-on:click="open = null" class="fixed inset-0 z-50 flex items-center justify-center bg-black/90 p-4">
        <img :src="open" alt="" class="max-h-full max-w-full rounded-(--site-radius)" />
    </div>
</section>
