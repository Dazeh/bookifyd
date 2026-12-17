<?php

use App\Models\Shop;
use App\Support\ShopPageAccess;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/** A shop's news page (/news): its posts, newest first. */
new class extends Component {
    use WithPagination;

    #[Locked]
    public Shop $shop;

    public function mount(Shop $shop): void
    {
        ShopPageAccess::check($shop);
        $this->shop = $shop;
    }

    public function rendering($view): void
    {
        $view->layout('components.layouts.shop', [
            'shop' => $this->shop,
            'site' => $this->shop->site(),
            'indexed' => true,
            'canonical' => $this->shop->newsUrl(),
            'description' => 'News, offers and tips from '.$this->shop->name.'.',
        ])->title('News · '.$this->shop->name);
    }

    public function with(): array
    {
        return ['posts' => $this->shop->posts()->published()->latest('published_at')->paginate(12)];
    }
}; ?>

<div class="mx-auto max-w-6xl px-4 pb-20 pt-10">
    <h1 class="site-heading text-4xl font-bold">News</h1>
    <p class="mt-2 text-lg text-(--site-muted)">News, offers and tips from {{ $shop->name }}.</p>

    @if ($posts->isEmpty())
        <p class="mt-12 rounded-(--site-radius) border border-dashed border-(--site-border) p-10 text-center text-(--site-muted)">Nothing here yet. Check back soon.</p>
    @else
        <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($posts as $post)
                @include('shop-site.post-card', ['post' => $post])
            @endforeach
        </div>
        <div class="mt-10">{{ $posts->links() }}</div>
    @endif
</div>
