{{-- A stamp card showing the shop's loyalty scheme. For show: stamps are given in the shop. --}}
@php($visits = (int) $site->setting($section, 'visits'))
@php($reward = $site->setting($section, 'reward'))
@php($intro = $site->setting($section, 'intro'))
@php($note = $site->setting($section, 'note'))
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-3xl px-4 text-center">
        <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
        @if ($intro)
            <p class="mx-auto mt-3 max-w-2xl text-lg text-(--site-muted)">{{ $intro }}</p>
        @endif
        <div class="mx-auto mt-8 max-w-lg rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6 text-(--site-text) shadow-sm">
            <div class="flex items-center justify-between text-left">
                <span class="site-heading text-lg font-semibold">{{ $site->shop->name }}</span>
                <span class="text-xs font-semibold uppercase tracking-wide text-(--site-muted)">Loyalty card</span>
            </div>
            <ol @class(['mt-5 grid gap-3', 'grid-cols-3' => $visits <= 3, 'grid-cols-4' => $visits === 4 || $visits === 8, 'grid-cols-5' => $visits === 5 || $visits === 10, 'grid-cols-6' => in_array($visits, [6, 12], true), 'grid-cols-7' => $visits === 7, 'grid-cols-3 sm:grid-cols-9' => $visits === 9, 'grid-cols-4 sm:grid-cols-6' => $visits === 11]) aria-label="{{ $visits }} visits">
                @foreach (range(1, $visits) as $n)
                    @if ($n < $visits)
                        <li class="flex aspect-square items-center justify-center rounded-full border-2 border-dashed border-(--site-border) text-sm font-semibold text-(--site-muted)">{{ $n }}</li>
                    @else
                        <li class="flex aspect-square items-center justify-center rounded-full bg-(--btn) text-(--btn-fg)" title="{{ $reward }}"><flux:icon.gift class="size-1/2" /></li>
                    @endif
                @endforeach
            </ol>
            <p class="mt-5 text-lg font-semibold">Visit {{ $visits }}: {{ $reward }}</p>
        </div>
        @if ($note)
            <p class="mt-6 text-sm text-(--site-muted)">{{ $note }}</p>
        @endif
    </div>
</section>
