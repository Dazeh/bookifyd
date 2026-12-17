{{-- The shop's latest Instagram posts, from its connected account (App\Services\Instagram::feed). --}}
@php($posts = $site->instagramPosts($section))
@php($profile = $site->instagramProfileUrl())
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-6xl px-4">
        <div class="text-center">
            <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
            @if ($profile)
                <a href="{{ $profile }}" target="_blank" rel="noopener" class="mt-2 inline-block text-(--site-muted) hover:underline">{{ '@'.\App\Support\ShopSite::instagramUsername($profile) }}</a>
            @endif
        </div>
        <div @class(['mt-8 grid gap-2 sm:gap-3', 'grid-cols-2 sm:grid-cols-4' => count($posts) !== 6, 'grid-cols-2 sm:grid-cols-3' => count($posts) === 6])>
            @foreach ($posts as $post)
                <a href="{{ $post['permalink'] }}" target="_blank" rel="noopener" wire:key="ig-{{ $post['id'] }}"
                    class="group relative block aspect-square overflow-hidden rounded-[min(var(--site-radius),0.75rem)] bg-(--site-alt)">
                    <img src="{{ $post['image'] }}" alt="{{ $post['caption'] ?: 'Instagram post' }}" loading="lazy" class="size-full object-cover transition duration-300 group-hover:scale-105" />
                    @if ($post['video'])
                        <flux:icon.play class="absolute right-2 top-2 size-5 text-white drop-shadow" />
                    @endif
                </a>
            @endforeach
        </div>
        @if (($section['settings']['button'] ?? true) && $profile)
            <div class="mt-8 text-center">
                <a href="{{ $profile }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-(--site-radius) bg-(--btn) px-5 py-3 text-sm font-semibold text-(--btn-fg) transition hover:opacity-90">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4.5"/><circle cx="17.5" cy="6.5" r="0.75" fill="currentColor" stroke="none"/></svg>
                    Follow us
                </a>
            </div>
        @endif
    </div>
</section>
