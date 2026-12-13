{{-- Featured services: names, prices and durations come from the service list, so they never go stale. --}}
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-6xl px-4">
        <div class="text-center">
            <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
            @if ($intro = $site->setting($section, 'intro'))
                <p class="mt-2 text-(--site-muted)">{{ $intro }}</p>
            @endif
        </div>
        <div class="mt-10 flex flex-wrap justify-center gap-5">
            @foreach ($site->offerServices($section) as ['service' => $service, 'badge' => $badge])
                {{-- Three to a row on wide screens (two gaps of 1.25rem between them), still centred when there are fewer. --}}
                <div class="relative flex w-full max-w-sm flex-col lg:w-[calc((100%-2.5rem)/3)] lg:max-w-none rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6" wire:key="offer-{{ $service->id }}">
                    @if ($badge)
                        <span class="absolute -top-3 left-6 rounded-full bg-(--btn) px-3 py-1 text-xs font-semibold text-(--btn-fg)">{{ $badge }}</span>
                    @endif
                    <h3 class="site-heading text-xl font-semibold">{{ $service->name }}</h3>
                    <p class="mt-1 text-sm text-(--site-muted)">{{ $service->formattedDuration() }}</p>
                    @if ($service->description)
                        <p class="mt-3 line-clamp-3 flex-1 text-sm text-(--site-muted)">{{ $service->description }}</p>
                    @else
                        <div class="flex-1"></div>
                    @endif
                    <div class="mt-5 flex items-center justify-between gap-4">
                        <span class="text-2xl font-bold">{{ $service->formattedPrice() }}</span>
                        <button type="button" wire:click="selectService({{ $service->id }})"
                            class="rounded-(--site-radius) bg-(--btn) px-4 py-2 text-sm font-semibold text-(--btn-fg) hover:opacity-90">Book</button>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>
