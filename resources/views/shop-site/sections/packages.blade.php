{{-- Prepaid bundles from Services → Packages. Sold in the shop, so there's no buy button: a note says how. --}}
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
        <div class="mt-10 flex flex-wrap justify-center gap-5">
            @foreach ($site->packagesForSale() as $package)
                <div class="flex w-full max-w-sm flex-col rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6 text-(--site-text) lg:w-[calc((100%-2.5rem)/3)] lg:max-w-none" wire:key="package-{{ $package->id }}">
                    <h3 class="site-heading text-xl font-semibold">{{ $package->name }}</h3>
                    <p class="mt-1 text-sm text-(--site-muted)">{{ $package->sessions }} × {{ $package->service->name }}</p>
                    <p class="mt-4 text-3xl font-bold">{{ $shop->formatMoney($package->price) }}</p>
                    <ul class="mt-4 flex-1 space-y-2 text-sm">
                        <li class="flex gap-2"><flux:icon.check variant="micro" class="mt-0.5 shrink-0 text-(--brand)" /> {{ $shop->formatMoney((int) round($package->price / max(1, $package->sessions))) }} a visit</li>
                        @if ($package->savingAmount() > 0)
                            <li class="flex gap-2 font-semibold"><flux:icon.check variant="micro" class="mt-0.5 shrink-0 text-(--brand)" /> Save {{ $shop->formatMoney($package->savingAmount()) }}</li>
                        @endif
                        @if ($package->valid_months)
                            <li class="flex gap-2"><flux:icon.check variant="micro" class="mt-0.5 shrink-0 text-(--brand)" /> Use within {{ $package->valid_months }} {{ Str::plural('month', $package->valid_months) }}</li>
                        @endif
                    </ul>
                </div>
            @endforeach
        </div>
        @if ($note)
            <p class="mt-8 text-center text-(--site-muted)">{{ $note }}</p>
        @endif
    </div>
</section>
