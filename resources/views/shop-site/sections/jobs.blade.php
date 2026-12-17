{{-- Open roles and chairs to rent, with a form to apply (emailed to the shop). --}}
@php($intro = $site->setting($section, 'intro'))
@php($roles = $site->jobRoles($section))
@php($apply = (bool) ($section['settings']['apply'] ?? true))
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-3xl px-4">
        <div class="text-center">
            <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
            @if ($intro)
                <p class="mx-auto mt-3 max-w-2xl text-lg text-(--site-muted)">{{ $intro }}</p>
            @endif
        </div>
        <div class="mt-8 space-y-3">
            @foreach ($roles as $role)
                <div class="rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-5 text-(--site-text)">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 class="text-lg font-semibold">{{ $role['title'] }}</h3>
                        @if ($role['kind'])
                            <span class="rounded-full border border-(--site-border) px-2.5 py-0.5 text-xs font-medium text-(--site-muted)">{{ $role['kind'] }}</span>
                        @endif
                    </div>
                    @if ($role['details'])
                        <p class="mt-2 whitespace-pre-line text-(--site-muted)">{{ $role['details'] }}</p>
                    @endif
                </div>
            @endforeach
        </div>
        @if ($apply)
            <div class="mt-10">
                <h3 class="site-heading mb-4 text-center text-xl font-semibold">Apply</h3>
                <livewire:public.job-application :shop="$site->shop" :roles="array_column($roles, 'title')" :button="$site->setting($section, 'button')"
                    :preview="$preview ?? false" :key="'jobs-'.$section['id']" />
            </div>
        @else
            <p class="mt-8 text-center text-(--site-muted)">
                Interested? Get in touch{{ $site->shop->phone ? ' on '.$site->shop->phone : '' }}{{ $site->enquiryEmail() ? ($site->shop->phone ? ' or at ' : ' at ').$site->enquiryEmail() : '' }}, or pop in and say hello.
            </p>
        @endif
    </div>
</section>
