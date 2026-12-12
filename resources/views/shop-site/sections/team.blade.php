<section id="{{ $anchor }}" class="scroll-mt-(--site-header-h-sm) sm:scroll-mt-(--site-header-h) py-16">
    <div class="mx-auto max-w-6xl px-4">
        <div class="text-center">
            <h2 class="site-heading text-3xl font-bold">{{ $site->setting($section, 'heading') }}</h2>
            @if ($intro = $site->setting($section, 'intro'))
                <p class="mt-2 text-(--site-muted)">{{ $intro }}</p>
            @endif
        </div>
        <div class="mt-10 flex flex-wrap justify-center gap-8">
            @foreach ($team as $member)
                <div class="w-full max-w-64 text-center sm:max-w-48" wire:key="team-{{ $member->id }}">
                    @if ($member->avatarUrl())
                        <img src="{{ $member->avatarUrl() }}" alt="{{ $member->name }}" class="mx-auto size-32 rounded-full object-cover" />
                    @else
                        <div class="mx-auto flex size-32 items-center justify-center rounded-full text-3xl font-semibold text-white" style="background: {{ $member->color }}">{{ $member->initials() }}</div>
                    @endif
                    <div class="mt-4 font-semibold">{{ $member->name }}</div>
                    @if ($member->title)
                        <div class="text-sm text-(--site-muted)">{{ $member->title }}</div>
                    @endif
                    @if ($member->bio)
                        <p class="mt-2 line-clamp-4 text-sm text-(--site-muted)">{{ $member->bio }}</p>
                    @endif
                    @if ($links = $member->socialLinks())
                        <div class="mt-3 flex justify-center gap-1">
                            @foreach ($links as $label => $url)
                                <a href="{{ $url }}" target="_blank" rel="noopener nofollow" title="{{ $label }}"
                                    aria-label="{{ $member->name }} on {{ $label }}"
                                    class="flex size-9 items-center justify-center rounded-full text-(--site-muted) transition hover:bg-(--site-border) hover:text-(--site-text)">
                                    <x-social-icon :name="$label" class="size-5" />
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</section>
