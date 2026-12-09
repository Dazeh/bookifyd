@php($shop = $site->shop)
{{-- Shops selling vouchers through us show their own amounts, each linking to the buy page; others show what they typed and their own link. --}}
@php($selling = \App\Services\GiftVouchers::sellsOnline($shop))
@php($amounts = $selling ? \App\Services\GiftVouchers::amounts($shop) : \App\Support\ShopSite::voucherAmounts($section))
@php($link = $selling ? \App\Services\GiftVouchers::buyUrl($shop) : \App\Support\ShopSite::webLink($section['settings']['link'] ?? null))
@php($intro = $site->setting($section, 'intro'))
@php($note = $site->setting($section, 'note'))
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-5xl px-4 text-center">
        <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
        @if ($intro)
            <p class="mx-auto mt-3 max-w-2xl text-lg text-(--site-muted)">{{ $intro }}</p>
        @endif

        @if ($amounts)
            <ul class="mt-10 flex flex-wrap justify-center gap-4" aria-label="Voucher amounts">
                @foreach ($amounts as $amount)
                    {{-- A little gift card in the button colour. --}}
                    <li class="relative">
                    <{{ $selling ? 'a' : 'div' }} @if ($selling) href="{{ \App\Services\GiftVouchers::buyUrl($shop, $amount) }}" @endif class="relative flex aspect-[8/5] w-40 flex-col justify-between overflow-hidden rounded-[max(var(--site-radius),0.75rem)] bg-(--btn) p-4 text-left text-(--btn-fg) shadow-md transition hover:-translate-y-0.5 hover:shadow-lg sm:w-48">
                        <span class="pointer-events-none absolute -bottom-10 -right-8 size-28 rounded-full bg-current opacity-10" aria-hidden="true"></span>
                        <span class="pointer-events-none absolute -right-2 -top-12 size-20 rounded-full bg-current opacity-[0.07]" aria-hidden="true"></span>
                        <div class="flex items-center justify-between gap-2 text-[11px] font-semibold uppercase tracking-wider opacity-80">
                            <span class="truncate">{{ $shop->name }}</span>
                            <flux:icon.gift class="size-4 shrink-0" />
                        </div>
                        <div class="text-3xl font-bold tracking-tight">{{ $shop->formatMoney($amount) }}</div>
                        <div class="text-[11px] opacity-80">{{ $selling ? 'Buy now' : 'Gift voucher' }}</div>
                    </{{ $selling ? 'a' : 'div' }}>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="mt-10">
            @if ($link)
                <a href="{{ $link }}" @unless ($selling) target="_blank" rel="noopener" @endunless class="inline-flex items-center gap-2 rounded-(--site-radius) bg-(--btn) px-5 py-3 text-sm font-semibold text-(--btn-fg) hover:opacity-90">
                    <flux:icon.gift class="size-4" /> {{ $site->setting($section, 'button') }}
                </a>
            @else
                <p class="text-(--site-muted)">
                    To buy one,
                    @if ($shop->phone)
                        call us on <a href="tel:{{ $shop->phone }}" class="font-semibold text-(--site-text) underline underline-offset-2">{{ $shop->phone }}</a> or
                    @endif
                    ask us at your next visit.
                </p>
            @endif
            @if ($note)
                <p class="mt-4 text-xs text-(--site-muted)">{{ $note }}</p>
            @endif
        </div>
    </div>
</section>
