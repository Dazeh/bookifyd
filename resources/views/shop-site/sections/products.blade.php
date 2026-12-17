{{-- What the shop sells, from Services → Products. Bought in the shop, so there's no checkout: a note says how. --}}
@php($shop = $site->shop)
@php($intro = $site->setting($section, 'intro'))
@php($note = $site->setting($section, 'note'))
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-6xl px-4">
        <div class="text-center">
            <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
            @if ($intro)
                <p class="mx-auto mt-3 max-w-2xl text-lg text-(--site-muted)">{{ $intro }}</p>
            @endif
        </div>
        <div class="mt-10 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($site->productsForSale() as $product)
                <div class="flex flex-col overflow-hidden rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) text-(--site-text)" wire:key="product-{{ $product->id }}">
                    @if ($photo = $product->photoUrl())
                        <img src="{{ $photo }}" alt="{{ $product->name }}" loading="lazy" class="aspect-square w-full object-cover" />
                    @endif
                    <div class="flex flex-1 flex-col gap-1 p-4">
                        @if ($product->brand)
                            <p class="text-xs font-semibold uppercase tracking-wide text-(--site-muted)">{{ $product->brand }}</p>
                        @endif
                        <h3 class="font-semibold">{{ $product->name }}</h3>
                        @if ($product->description)
                            <p class="flex-1 text-sm text-(--site-muted)">{{ $product->description }}</p>
                        @endif
                        <p class="mt-2 text-lg font-bold">{{ $shop->formatMoney($product->price) }}</p>
                    </div>
                </div>
            @endforeach
        </div>
        @if ($note)
            <p class="mt-8 text-center text-(--site-muted)">{{ $note }}</p>
        @endif
    </div>
</section>
