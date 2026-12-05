<section id="{{ $anchor }}" class="bg-(--brand) text-(--brand-fg)" x-data="{ open: true }" x-show="open">
    <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-2.5 text-sm font-medium">
        <flux:icon.megaphone class="size-4 shrink-0" />
        <p class="flex-1 text-center">{{ $section['settings']['text'] }}</p>
        <button type="button" x-on:click="open = false" class="-mr-1 shrink-0 rounded p-1 opacity-80 hover:opacity-100" aria-label="Dismiss">
            <flux:icon.x-mark class="size-4" />
        </button>
    </div>
</section>
