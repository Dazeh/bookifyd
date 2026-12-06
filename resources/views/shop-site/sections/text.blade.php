<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-3xl px-4">
        @if ($heading = $site->setting($section, 'heading'))
            <h2 class="site-heading text-3xl font-bold">{{ $heading }}</h2>
        @endif
        @if ($body = $site->setting($section, 'body'))
            <p class="mt-5 whitespace-pre-line text-lg leading-relaxed text-(--site-muted)">{{ $body }}</p>
        @endif
    </div>
</section>
