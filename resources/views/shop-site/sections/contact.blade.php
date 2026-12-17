{{-- Buttons to message or call the shop. Each shows only when its number or link is filled in. --}}
@php($intro = $site->setting($section, 'intro'))
@php($icons = [
    'whatsapp' => '<svg class="size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.04 2a9.9 9.9 0 0 0-8.5 15l-1.4 5 5.2-1.36A9.9 9.9 0 1 0 12.04 2Zm0 18.1a8.2 8.2 0 0 1-4.2-1.15l-.3-.18-3.08.8.82-3-.2-.31a8.2 8.2 0 1 1 6.96 3.84Zm4.5-6.14c-.25-.12-1.46-.72-1.69-.8-.23-.09-.39-.13-.56.12-.16.25-.64.8-.79.97-.14.16-.29.18-.54.06a6.7 6.7 0 0 1-3.32-2.9c-.25-.43.25-.4.72-1.33.08-.16.04-.3-.02-.43-.06-.12-.56-1.35-.77-1.85-.2-.48-.4-.42-.56-.43h-.48a.92.92 0 0 0-.67.31 2.8 2.8 0 0 0-.87 2.08 4.9 4.9 0 0 0 1.02 2.58 11.2 11.2 0 0 0 4.29 3.79c1.6.69 2.22.75 3.02.63.49-.07 1.46-.6 1.67-1.18.2-.58.2-1.07.14-1.18-.06-.1-.22-.16-.47-.28Z"/></svg>',
    'instagram' => '<svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4.5"/><circle cx="17.5" cy="6.5" r="0.75" fill="currentColor" stroke="none"/></svg>',
    'facebook' => '<svg class="size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2C6.36 2 2 6.13 2 11.7c0 2.91 1.2 5.42 3.15 7.16v3.6l3.04-1.67c.85.24 1.75.36 2.81.36 5.64 0 10-4.13 10-9.7S17.64 2 12 2Zm1 13.06-2.55-2.73-4.98 2.73 5.48-5.82 2.61 2.73 4.92-2.73L13 15.06Z"/></svg>',
])
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-3xl px-4 text-center">
        <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
        @if ($intro)
            <p class="mx-auto mt-3 max-w-2xl text-lg text-(--site-muted)">{{ $intro }}</p>
        @endif
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            @foreach ($site->contactButtons($section) as $button)
                <a href="{{ $button['url'] }}" @if (str_starts_with($button['url'], 'http')) target="_blank" rel="noopener" @endif
                    @class([
                        'inline-flex items-center gap-2 rounded-(--site-radius) px-5 py-3 text-sm font-semibold transition hover:opacity-90',
                        'bg-(--btn) text-(--btn-fg)' => $loop->first,
                        'border border-(--site-border) bg-(--site-surface) text-(--site-text) hover:border-(--btn)' => ! $loop->first,
                    ])>
                    @if (isset($icons[$button['key']]))
                        {!! $icons[$button['key']] !!}
                    @else
                        <flux:icon :name="$button['key'] === 'call' ? 'phone' : 'envelope'" class="size-5" />
                    @endif
                    {{ $button['label'] }}
                </a>
            @endforeach
        </div>
    </div>
</section>
