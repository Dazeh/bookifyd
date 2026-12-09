<section id="{{ $anchor }}" class="bg-(--brand) py-14 text-(--brand-fg) [--site-heading:currentColor]">
    <div class="mx-auto flex max-w-5xl flex-col items-center gap-5 px-4 text-center">
        <h2 class="site-heading text-2xl font-bold sm:text-3xl">{{ $site->setting($section, 'heading') }}</h2>
        <a href="#services" class="rounded-(--site-radius) bg-(--brand-fg) px-5 py-3 text-sm font-semibold text-(--brand) hover:opacity-90">{{ $site->setting($section, 'button') }}</a>
    </div>
</section>
