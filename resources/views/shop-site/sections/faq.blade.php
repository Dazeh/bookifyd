<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-3xl px-4">
        <h2 class="site-heading text-center text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
        <div class="mt-10 divide-y divide-(--site-border) border-y border-(--site-border)">
            @foreach ($section['settings']['items'] as $i => $item)
                @continue(blank($item['question']) || blank($item['answer']))
                <details class="group py-4" wire:key="faq-{{ $i }}">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold [&::-webkit-details-marker]:hidden">
                        {{ $item['question'] }}
                        <flux:icon.plus class="size-5 shrink-0 text-(--site-muted) transition group-open:rotate-45" />
                    </summary>
                    <p class="mt-3 whitespace-pre-line leading-relaxed text-(--site-muted)">{{ $item['answer'] }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>
