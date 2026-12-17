{{-- Join the waitlist for a day: emailed when a time opens up (App\Services\Waitlist). --}}
@php($intro = $site->setting($section, 'intro'))
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-2xl px-4">
        <h2 class="site-heading text-center text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
        @if ($intro)
            <p class="mx-auto mt-3 max-w-xl text-center text-lg text-(--site-muted)">{{ $intro }}</p>
        @endif
        <div class="mt-8">
            <livewire:public.waitlist-signup :shop="$site->shop" :button="$site->setting($section, 'button')"
                :preview="$preview ?? false" :key="'waitlist-'.$section['id']" />
        </div>
    </div>
</section>
