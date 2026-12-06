<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) border-t border-(--site-border) bg-(--site-alt) py-16">
    <div class="mx-auto grid max-w-5xl gap-10 px-4 md:grid-cols-2">
        <div>
            <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
            <ul class="mt-6 space-y-4">
                @if ($shop->fullAddress())
                    <li class="flex gap-3"><flux:icon.map-pin class="mt-0.5 size-5 shrink-0 text-(--site-muted)" /> {{ $shop->fullAddress() }}</li>
                @endif
                @if ($shop->phone)
                    <li class="flex gap-3"><flux:icon.phone class="mt-0.5 size-5 shrink-0 text-(--site-muted)" /> <a href="tel:{{ $shop->phone }}" class="hover:underline">{{ $shop->phone }}</a></li>
                @endif
                @if ($shop->email)
                    <li class="flex gap-3"><flux:icon.envelope class="mt-0.5 size-5 shrink-0 text-(--site-muted)" /> <a href="mailto:{{ $shop->email }}" class="hover:underline">{{ $shop->email }}</a></li>
                @endif
            </ul>
            @if ($section['settings']['directions'] && ($directions = $site->directionsUrl()))
                <a href="{{ $directions }}" target="_blank" rel="noopener" class="mt-6 inline-flex items-center gap-2 rounded-(--site-radius) bg-(--brand) px-4 py-2 text-sm font-semibold text-(--brand-fg) hover:opacity-90">
                    <flux:icon.map class="size-4" /> Get directions
                </a>
            @endif
        </div>

        <div class="rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6">
            <h3 class="font-semibold">Opening hours</h3>
            @if ($openingHours->isNotEmpty())
                <dl class="mt-4 space-y-2 text-sm">
                    @foreach (\App\Models\WorkingHour::DAYS as $dow => $dayName)
                        <div class="flex justify-between gap-4">
                            <dt>{{ $dayName }}</dt>
                            <dd class="text-(--site-muted)">
                                {{ $openingHours->has($dow) ? $openingHours[$dow]->map(fn ($h) => substr($h->starts_at, 0, 5).'–'.substr($h->ends_at, 0, 5))->implode(', ') : 'Closed' }}
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @else
                <p class="mt-4 text-sm text-(--site-muted)">Get in touch for our opening times.</p>
            @endif
        </div>
    </div>

    @if ($section['settings']['map'] && ($pin = $site::pin($section)))
        <div class="mx-auto mt-10 max-w-5xl px-4">
            {{-- Drawn by siteMap() in resources/js/app.js; the key redraws it when the pin moves. --}}
            <div wire:ignore wire:key="map-{{ $section['id'] }}-{{ implode(',', $pin) }}"
                x-data x-init="window.siteMap($el, { pin: {{ json_encode($pin) }}, colour: getComputedStyle($el).getPropertyValue('--brand') })"
                role="img" aria-label="Map showing where {{ $shop->name }} is"
                class="relative z-0 h-80 w-full overflow-hidden rounded-(--site-radius) border border-(--site-border) bg-(--site-surface)"></div>
        </div>
    @endif
</section>
