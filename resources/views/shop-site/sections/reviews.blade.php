@php
    $verified = ($section['settings']['verified'] ?? true) ? $site->verifiedReviews() : collect();
    $rating = ($section['settings']['verified'] ?? true) && ($section['settings']['show_rating'] ?? true) ? $site->shop->rating() : ['count' => 0];
    $quotes = collect($section['settings']['items'])->filter(fn ($r) => filled($r['quote']));
@endphp
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) bg-(--site-alt) py-16">
    <div class="mx-auto max-w-6xl px-4">
        <h2 class="site-heading text-center text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>

        @if ($rating['count'] > 0)
            <div class="mt-4 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-(--site-muted)">
                <x-stars :rating="$rating['average']" size="size-5" />
                <span><strong class="text-(--site-text)">{{ number_format($rating['average'], 1) }}</strong> from {{ $rating['count'] }} {{ Str::plural('review', $rating['count']) }} by clients who booked</span>
            </div>
        @endif

        <div class="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($verified as $review)
                <figure class="flex flex-col rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6" wire:key="review-{{ $review->id }}">
                    <x-stars :rating="$review->rating" />
                    <blockquote class="mt-4 flex-1 leading-relaxed">“{{ $review->comment }}”</blockquote>
                    <figcaption class="mt-4 text-sm">
                        <span class="font-semibold text-(--site-muted)">{{ $review->reviewer_name }}</span>
                        <span class="mt-0.5 flex items-center gap-1 text-xs text-(--site-muted)">
                            <flux:icon.check-badge variant="mini" class="size-4 text-(--brand)" />
                            Verified visit{{ $review->staff ? ' with '.$review->staff->name : '' }} · {{ $review->created_at->format('M Y') }}
                        </span>
                    </figcaption>
                    @if ($review->reply)
                        <div class="mt-4 border-l-2 border-(--brand) pl-3 text-sm">
                            <div class="font-medium">Reply from {{ $site->shop->name }}</div>
                            <p class="mt-1 text-(--site-muted)">{{ $review->reply }}</p>
                        </div>
                    @endif
                </figure>
            @endforeach

            @foreach ($quotes as $review)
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
