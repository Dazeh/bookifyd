{{-- The shop site's top bar in miniature, for the section picker's sketches. Expects $mini, $h, $btn and $onPhoto. --}}
<div @class(['flex items-center justify-between gap-2 px-3 py-1.5', 'text-white' => $onPhoto, 'border-b border-(--site-border)' => ! $onPhoto])>
    <div class="flex min-w-0 items-center gap-1">
        @if ($mini['logo'])
            <img src="{{ $mini['logo'] }}" alt="" class="h-4 w-auto max-w-14 object-contain" />
        @else
            <span class="{{ $h }} truncate text-[9px]">{{ $mini['name'] }}</span>
        @endif
    </div>
    <div class="flex shrink-0 items-center gap-1.5 text-[7px]">
        <span class="opacity-75">Services</span>
        <span class="opacity-75">Team</span>
        <span class="opacity-75">Visit</span>
        <span class="{{ $btn }} px-1 py-[2px] text-[7px]">Book</span>
    </div>
</div>
