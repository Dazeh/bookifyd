<?php

use App\Models\Post;
use App\Models\Shop;
use App\Support\ShopPageAccess;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/** One news post on a shop's website (/news/{slug}). The team can see drafts, marked as such. */
new class extends Component {
    #[Locked]
    public Shop $shop;

    #[Locked]
    public Post $post;

    public function mount(Shop $shop, string $postSlug): void
    {
        ShopPageAccess::check($shop);
        $this->shop = $shop;
        $this->post = $shop->posts()->where('slug', $postSlug)
            ->when(! Auth::user()?->canAccessShop($shop), fn ($q) => $q->published())
            ->firstOrFail();
    }

    public function rendering($view): void
    {
        $post = $this->post;

        $view->layout('components.layouts.shop', [
            'shop' => $this->shop,
            'site' => $this->shop->site(),
            'indexed' => $post->isPublished(),
            'canonical' => $post->url(),
            'description' => $post->summary(300),
            'structured' => [array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'BlogPosting',
                'headline' => $post->title,
                'description' => $post->summary(300),
                'image' => $post->coverUrl(),
                'datePublished' => $post->published_at?->toAtomString(),
                'dateModified' => $post->updated_at->toAtomString(),
                'url' => $post->url(),
                'publisher' => ['@id' => $this->shop->bookingUrl().'#business'],
            ])],
        ])->title($post->title.' · '.$this->shop->name);
    }

    public function with(): array
    {
        return [
            'more' => $this->shop->posts()->published()->whereKeyNot($this->post->id)->latest('published_at')->limit(3)->get(),
        ];
    }
}; ?>

<div class="pb-20">
    <article class="mx-auto max-w-3xl px-4 pt-8">
        <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-sm text-(--site-muted)">
            <a href="{{ $shop->bookingUrl() }}" class="hover:text-(--site-text)">Home</a><span aria-hidden="true">/</span>
            <a href="{{ $shop->newsUrl() }}" class="hover:text-(--site-text)">News</a>
        </nav>

        @unless ($post->isPublished())
            <p class="mt-6 rounded-(--site-radius) bg-amber-100 px-4 py-2 text-sm text-amber-900">
                {{ $post->published_at ? 'Scheduled for '.$post->published_at->timezone($shop->timezone)->format('j F, H:i').'.' : 'Draft.' }} Only your team can see this.
            </p>
        @endunless

        <h1 class="site-heading mt-6 text-4xl font-bold sm:text-5xl">{{ $post->title }}</h1>
        <p class="mt-4 text-(--site-muted)">
            @if ($post->published_at)
                <time datetime="{{ $post->published_at->toDateString() }}">{{ $post->published_at->format('j F Y') }}</time> ·
            @endif
            {{ $post->readingMinutes() }} min read
        </p>

        @if ($cover = $post->coverUrl())
            <img src="{{ $cover }}" alt="" class="mt-8 aspect-[16/9] w-full rounded-(--site-radius) object-cover" />
        @endif

        <div class="site-prose mt-8 text-lg leading-relaxed">{!! $post->bodyHtml() !!}</div>

        <div class="mt-12 flex flex-wrap items-center justify-between gap-4 rounded-(--site-radius) bg-(--site-alt) p-6">
            <p class="site-heading text-xl font-semibold">Fancy booking in?</p>
            <a href="{{ $shop->bookingUrl() }}#services" class="rounded-(--site-radius) bg-(--btn) px-5 py-3 font-semibold text-(--btn-fg) hover:opacity-90">Book now</a>
        </div>
    </article>

    @if ($more->isNotEmpty())
        <section class="mx-auto mt-16 max-w-6xl px-4">
            <h2 class="site-heading text-2xl font-bold">More news</h2>
            <div class="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($more as $other)
                    @include('shop-site.post-card', ['post' => $other])
                @endforeach
            </div>
        </section>
    @endif
</div>
