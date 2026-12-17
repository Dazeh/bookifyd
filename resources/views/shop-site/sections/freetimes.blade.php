{{-- The next free times for one service. Each opens the booking steps on that time, straight to their details. --}}
@php($shop = $site->shop)
@php($intro = $site->setting($section, 'intro'))
@php($service = $site->freeTimesService($section))
@php($times = $site->freeTimes($section))
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-4xl px-4 text-center">
        <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
        @if ($intro)
            <p class="mx-auto mt-3 max-w-2xl text-lg text-(--site-muted)">{{ $intro }}</p>
        @endif
        @if ($service)
            <p class="mt-4 text-sm font-medium">
                {{ $service->name }} <span class="text-(--site-muted)">· {{ $service->formattedDuration() }} · {{ $service->formattedPrice() }}</span>
            </p>
        @endif
        <ul class="mt-6 flex flex-wrap justify-center gap-3">
            @foreach ($times as $slot)
                <li>
                    <a href="{{ $slot['url'] }}" class="flex min-w-28 flex-col items-center rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) px-4 py-3 text-(--site-text) transition hover:border-(--btn) hover:shadow-sm">
                        <span class="text-xs font-semibold uppercase tracking-wide text-(--site-muted)">{{ $slot['label'] }}</span>
                        <span class="mt-0.5 text-xl font-bold tabular-nums">{{ $slot['time'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        @if ($service)
            <a href="{{ $shop->serviceUrl($service) }}" class="mt-6 inline-block text-sm font-semibold underline-offset-2 hover:underline">See every time <span aria-hidden="true">→</span></a>
        @endif
    </div>
</section>
