{{-- Picking a service starts the booking steps; "Details" opens its own page. --}}
@php
    // "Next free: tomorrow, 10:30" under each service, if the owner has turned it on.
    $showNextFree = (bool) ($section['settings']['next_free'] ?? false);
    $availability = $showNextFree ? app(\App\Services\AvailabilityService::class) : null;
@endphp
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) bg-(--site-alt) py-16"
    x-data="{ shots: null, i: 0, title: '' }" x-on:keydown.escape.window="shots = null"
    x-on:keydown.arrow-right.window="shots && (i = (i + 1) % shots.length)" x-on:keydown.arrow-left.window="shots && (i = (i + shots.length - 1) % shots.length)">
    <div class="mx-auto max-w-4xl px-4">
        <div class="text-center">
            <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
            @if ($intro = $site->setting($section, 'intro'))
                <p class="mt-2 text-(--site-muted)">{{ $intro }}</p>
            @endif
            @if ($this->mustLogIn)
                <p class="mt-2 text-sm text-(--site-muted)">You'll be asked to log in, or create a free account, to book.</p>
            @endif
        </div>

        @forelse ($categories as $category)
            <div class="mt-10">
                <h3 class="mb-3 text-sm font-semibold uppercase tracking-widest text-(--site-muted)">{{ $category['name'] }}</h3>
                <div class="divide-y divide-(--site-border) overflow-hidden rounded-(--site-radius) border border-(--site-border) bg-(--site-surface)">
                    @foreach ($category['services'] as $service)
                        <div wire:key="svc-{{ $service->id }}" class="transition hover:bg-(--site-alt)">
                        <button type="button" wire:click="selectService({{ $service->id }})"
                            class="group flex w-full items-center gap-4 p-5 text-left">
                            <div class="min-w-0 flex-1">
                                <div class="font-semibold">{{ $service->name }}</div>
                                <div class="text-sm text-(--site-muted)">{{ $service->formattedDuration() }}</div>
                                @if ($showNextFree && ($nextFree = $availability->nextFreeLabel($shop, $service)))
                                    <div class="mt-1 inline-flex items-center gap-1.5 text-xs font-medium text-(--site-muted)"><span class="size-2 rounded-full bg-green-500" aria-hidden="true"></span> Next free: {{ $nextFree }}</div>
                                @endif
                                @if ($service->description)
                                    <div class="mt-1 line-clamp-2 text-sm text-(--site-muted)">{{ $service->description }}</div>
                                @endif
                            </div>
                            <div class="text-right font-semibold">{{ $service->formattedPrice() }}</div>
                            <span class="rounded-(--site-radius) bg-(--btn) px-3 py-1 text-xs font-semibold text-(--btn-fg) transition group-hover:opacity-90">Book</span>
                        </button>
                        {{-- Its own page, with more about it: tapping the row still goes straight to booking. --}}
                        <a href="{{ $shop->servicePageUrl($service) }}" class="-mt-3 mb-3 ml-5 inline-flex items-center gap-1 text-sm font-medium text-(--site-muted) underline-offset-2 hover:text-(--site-text) hover:underline">Details<span class="sr-only"> about {{ $service->name }}</span> <span aria-hidden="true">→</span></a>
                        @if ($urls = $service->photoUrls())
                            {{-- Examples of the work: tap to see them full size. --}}
                            <div class="-mt-2 flex gap-2 overflow-x-auto px-5 pb-5">
                                @foreach ($urls as $n => $url)
                                    <button type="button" x-on:click="shots = @js($urls); i = {{ $n }}; title = @js($service->name)"
                                        class="shrink-0 overflow-hidden rounded-[calc(var(--site-radius)/2)]" aria-label="See photo {{ $n + 1 }} of {{ $service->name }}">
                                        <img src="{{ $url }}" alt="" loading="lazy" class="size-16 object-cover transition duration-300 hover:scale-105 sm:size-20" />
                                    </button>
                                @endforeach
                            </div>
                        @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @empty
            <div class="mt-10 rounded-(--site-radius) border border-dashed border-(--site-border) p-10 text-center text-(--site-muted)">
                Online booking is coming soon. Give us a call to book in the meantime.
            </div>
        @endforelse
    </div>

    {{-- Photo viewer --}}
    <template x-teleport="body">
        <div x-show="shots" x-cloak x-transition.opacity x-on:click.self="shots = null" class="fixed inset-0 z-50 flex flex-col items-center justify-center gap-3 bg-black/90 p-4">
            <button type="button" x-on:click="shots = null" class="absolute right-4 top-4 rounded-full p-2 text-white/80 hover:text-white" aria-label="Close">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
            <img x-bind:src="shots?.[i]" x-bind:alt="title" class="max-h-[80vh] max-w-full rounded-lg object-contain" />
            <div class="flex items-center gap-4 text-sm text-white/80">
                <button type="button" x-show="shots?.length > 1" x-on:click="i = (i + shots.length - 1) % shots.length" class="rounded-full p-2 hover:text-white" aria-label="Previous photo">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
                </button>
                <span><span x-text="title"></span><span x-show="shots?.length > 1"> · <span x-text="i + 1"></span> of <span x-text="shots?.length"></span></span></span>
                <button type="button" x-show="shots?.length > 1" x-on:click="i = (i + 1) % shots.length" class="rounded-full p-2 hover:text-white" aria-label="Next photo">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
                </button>
            </div>
        </div>
    </template>
</section>
