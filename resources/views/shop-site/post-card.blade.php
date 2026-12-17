{{-- A news post in a list: on the news page and in the "Latest news" section. --}}
<a href="{{ $post->url() }}" wire:key="post-{{ $post->id }}" class="group flex flex-col overflow-hidden rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) text-(--site-text) transition hover:border-(--btn)">
    @if ($cover = $post->coverUrl())
        <img src="{{ $cover }}" alt="" loading="lazy" class="aspect-[16/9] w-full object-cover" />
    @endif
    <div class="flex flex-1 flex-col gap-2 p-5">
        <time datetime="{{ $post->published_at->toDateString() }}" class="text-sm text-(--site-muted)">{{ $post->published_at->format('j F Y') }}</time>
        <h3 class="site-heading text-xl font-semibold group-hover:underline">{{ $post->title }}</h3>
        <p class="flex-1 text-(--site-muted)">{{ $post->summary() }}</p>
        <span class="mt-2 text-sm font-semibold">Read more <span aria-hidden="true">→</span></span>
    </div>
</a>
