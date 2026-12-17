{{-- The newest posts from Website → News, with a link to them all. --}}
@php($intro = $site->setting($section, 'intro'))
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-6xl px-4">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
                @if ($intro)
                    <p class="mt-2 text-lg text-(--site-muted)">{{ $intro }}</p>
                @endif
            </div>
            <a href="{{ $site->shop->newsUrl() }}" class="text-sm font-semibold underline-offset-2 hover:underline">All news <span aria-hidden="true">→</span></a>
        </div>
        <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($site->latestPosts() as $post)
                @include('shop-site.post-card', ['post' => $post])
            @endforeach
        </div>
    </div>
</section>
