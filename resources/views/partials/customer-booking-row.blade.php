<a href="{{ $booking->manageUrl() }}" @unless (config('booking.shop_domain')) wire:navigate @endunless wire:key="b-{{ $booking->id }}" class="flex items-center gap-4 rounded-xl border border-zinc-200 p-4 hover:border-zinc-400 dark:border-zinc-700">
    <div class="w-14 shrink-0 text-center">
        <div class="text-xs uppercase text-zinc-500">{{ $booking->localStart()->format('M') }}</div>
        <div class="text-2xl font-bold">{{ $booking->localStart()->format('j') }}</div>
    </div>
    <div class="min-w-0 flex-1">
        <div class="font-medium">{{ $booking->serviceSummary() }} · {{ $booking->shop->name }}</div>
        <div class="text-sm text-zinc-500">{{ $booking->localStart()->format('D H:i') }} with {{ $booking->staff->name }}</div>
    </div>
    <flux:badge size="sm" :color="$booking->status->color()">{{ $booking->status->label() }}</flux:badge>
</a>
