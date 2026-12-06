<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) bg-(--site-alt) py-16">
    <div class="mx-auto max-w-6xl px-4">
        <h2 class="site-heading text-center text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
        <div class="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($section['settings']['items'] as $review)
                @continue(blank($review['quote']))
                <figure class="flex flex-col rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6">
                    <flux:icon.chat-bubble-left-ellipsis class="size-6 text-(--brand)" />
                    <blockquote class="mt-4 flex-1 leading-relaxed">“{{ $review['quote'] }}”</blockquote>
                    @if ($review['name'])
                        <figcaption class="mt-4 text-sm font-semibold text-(--site-muted)">{{ $review['name'] }}</figcaption>
                    @endif
                </figure>
            @endforeach
        </div>
    </div>
</section>
