@php($shop = $site->shop)
@php($plans = \App\Services\Memberships::plansFor($shop))
@php($intro = $site->setting($section, 'intro'))
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-6xl px-4">
        <div class="text-center">
            <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
            @if ($intro)
                <p class="mx-auto mt-3 max-w-2xl text-lg text-(--site-muted)">{{ $intro }}</p>
            @endif
        </div>
        <div class="mt-10 flex flex-wrap justify-center gap-5">
            @foreach ($plans as $plan)
                <div class="flex w-full max-w-sm flex-col rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6 text-(--site-text) lg:w-[calc((100%-2.5rem)/3)] lg:max-w-none" wire:key="plan-{{ $plan->id }}">
                    <h3 class="site-heading text-xl font-semibold">{{ $plan->name }}</h3>
                    <p class="mt-2"><span class="text-3xl font-bold">{{ $shop->formatMoney($plan->price) }}</span> <span class="text-(--site-muted)">a month</span></p>
                    <ul class="mt-4 flex-1 space-y-2 text-sm">
                        @foreach ($plan->benefits() as $line)
                            <li class="flex gap-2"><flux:icon.check variant="micro" class="mt-0.5 shrink-0 text-(--brand)" /> {{ $line }}</li>
                        @endforeach
                    </ul>
                    <a href="{{ $shop->membershipsUrl() }}" class="mt-6 rounded-(--site-radius) bg-(--btn) px-4 py-3 text-center text-sm font-semibold text-(--btn-fg) hover:opacity-90">Join</a>
                </div>
            @endforeach
        </div>
    </div>
</section>
