@php($figures = $site->statsFigures($section))
@php($awards = $site->awards($section))
@php($heading = $site->setting($section, 'heading'))
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-5xl px-4">
        @if ($heading)
            <h2 class="site-heading text-center text-3xl font-bold">{{ $heading }}</h2>
        @endif

        @if ($figures)
            <dl @class([
                'grid gap-x-6 gap-y-10 text-center',
                'mt-10' => $heading,
                'grid-cols-1' => count($figures) === 1,
                'grid-cols-2' => count($figures) > 1,
                'sm:grid-cols-3' => count($figures) === 3,
                'sm:grid-cols-4' => count($figures) >= 4,
            ])>
                @foreach ($figures as $figure)
                    {{-- The label comes first for screen readers (dt before dd), the number first on screen. --}}
                    <div class="flex flex-col-reverse items-center gap-1">
                        <dt class="text-sm text-(--site-muted)">{{ $figure['label'] }}</dt>
                        <dd class="site-heading flex items-center gap-1.5 text-4xl font-bold tracking-tight sm:text-5xl">
                            {{ $figure['value'] }}
                            @if ($figure['stars'])
                                <svg class="size-7 text-amber-400 sm:size-8" viewBox="0 0 20 20" fill="currentColor" aria-label="stars"><path d="M10 1.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L10 14.9l-5.2 2.7 1-5.8L1.5 7.7l5.9-.9L10 1.5z" /></svg>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        @endif

        @if ($awards)
            <ul @class(['flex flex-wrap justify-center gap-3', 'mt-12' => $figures || $heading])>
                @foreach ($awards as $award)
                    <li class="inline-flex items-center gap-2 rounded-full border border-(--site-border) px-4 py-2 text-sm font-medium">
                        <flux:icon.check-badge class="size-5 shrink-0 text-(--btn)" />
                        {{ $award }}
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
