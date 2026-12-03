<section id="{{ $anchor }}" class="scroll-mt-16 py-16">
    <div class="mx-auto max-w-3xl px-4 text-center">
        <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
        <p class="mt-5 whitespace-pre-line text-lg leading-relaxed text-(--site-muted)">{{ $site->setting($section, 'body') }}</p>
    </div>
</section>
