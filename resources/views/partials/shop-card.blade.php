<a href="{{ $shop->bookingUrl() }}" wire:navigate class="group flex gap-4 rounded-xl border border-zinc-200 bg-white p-4 transition hover:border-zinc-300 hover:shadow-sm dark:border-zinc-700 dark:bg-zinc-800">
    @if ($shop->logoUrl())
        <img src="{{ $shop->logoUrl() }}" alt="" class="size-16 shrink-0 rounded-lg object-cover" />
    @else
        <div class="flex size-16 shrink-0 items-center justify-center rounded-lg bg-zinc-900 text-lg font-bold text-white dark:bg-zinc-200 dark:text-zinc-900">{{ $shop->initials() }}</div>
    @endif
    <div class="min-w-0">
        <h3 class="truncate font-semibold group-hover:underline">{{ $shop->name }}</h3>
        <p class="text-sm text-zinc-500">{{ \App\Models\Shop::BUSINESS_TYPES[$shop->business_type] ?? 'Barbershop' }}</p>
        @if (($shop->reviews_count ?? 0) > 0)
            <p class="mt-1 flex items-center gap-1.5 text-sm">
                <x-stars :rating="$shop->reviews_avg_rating" size="size-3.5" />
                <span class="font-medium">{{ number_format((float) $shop->reviews_avg_rating, 1) }}</span>
                <span class="text-zinc-500">({{ $shop->reviews_count }})</span>
            </p>
        @endif
        @if ($shop->city)
            <p class="mt-1 flex items-center gap-1 text-sm text-zinc-500"><flux:icon.map-pin class="size-4" /> {{ $shop->city }}</p>
        @endif
    </div>
</a>
