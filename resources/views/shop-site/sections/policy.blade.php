{{-- Written from the shop's deposit and cancellation settings, so it always matches what happens at checkout. --}}
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-3xl px-4">
        <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
        <ul class="mt-6 space-y-3">
            @foreach ($site->policyLines() as $line)
                <li class="flex gap-3 leading-relaxed">
                    <flux:icon.check-circle class="mt-0.5 size-5 shrink-0 text-(--brand)" />
                    <span>{{ $line }}</span>
                </li>
            @endforeach
        </ul>
        @if ($extra = $section['settings']['body'])
            <p class="mt-6 whitespace-pre-line leading-relaxed text-(--site-muted)">{{ $extra }}</p>
        @endif
    </div>
</section>
