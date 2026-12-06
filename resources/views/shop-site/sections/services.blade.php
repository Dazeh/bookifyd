{{-- Picking a service starts the booking steps. --}}
<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) bg-(--site-alt) py-16">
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
                        <button type="button" wire:click="selectService({{ $service->id }})" wire:key="svc-{{ $service->id }}"
                            class="group flex w-full items-center gap-4 p-5 text-left transition hover:bg-(--site-alt)">
                            <div class="min-w-0 flex-1">
                                <div class="font-semibold">{{ $service->name }}</div>
                                <div class="text-sm text-(--site-muted)">{{ $service->formattedDuration() }}</div>
                                @if ($service->description)
                                    <div class="mt-1 line-clamp-2 text-sm text-(--site-muted)">{{ $service->description }}</div>
                                @endif
                            </div>
                            <div class="text-right font-semibold">{{ $service->formattedPrice() }}</div>
                            <span class="rounded-(--site-radius) bg-(--brand) px-3 py-1 text-xs font-semibold text-(--brand-fg) transition group-hover:opacity-90">Book</span>
                        </button>
                    @endforeach
                </div>
            </div>
        @empty
            <div class="mt-10 rounded-(--site-radius) border border-dashed border-(--site-border) p-10 text-center text-(--site-muted)">
                Online booking is coming soon. Give us a call to book in the meantime.
            </div>
        @endforelse
    </div>
</section>
