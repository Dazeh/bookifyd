{{-- Profile picture picker (see App\Livewire\Concerns\EditsStaffProfile).
     Needs $photo; optional $currentUrl (saved picture), $initials, $color, $canRemove. --}}
@php
    $preview = $photo?->isPreviewable() ? $photo->temporaryUrl() : null;
    $shown = $preview ?? ($currentUrl ?? null);
@endphp

<div class="flex items-center gap-4">
    <div class="relative shrink-0">
        @if ($shown)
            {{-- Falls back to initials if the saved picture can't be loaded. --}}
            <span x-data="{ broken: false }" class="block">
                <img src="{{ $shown }}" alt="" class="size-16 rounded-full object-cover" x-show="! broken" x-on:error="broken = true" />
                <span x-show="broken" x-cloak class="flex size-16 items-center justify-center rounded-full text-lg font-semibold text-white" style="background: {{ $color ?? '#a1a1aa' }}">{{ $initials ?? '?' }}</span>
            </span>
        @else
            <span class="flex size-16 items-center justify-center rounded-full text-lg font-semibold text-white" style="background: {{ $color ?? '#a1a1aa' }}">
                @if ($initials ?? null) {{ $initials }} @else <flux:icon.user class="size-7" /> @endif
            </span>
        @endif
        <div wire:loading.flex wire:target="photo" class="absolute inset-0 items-center justify-center rounded-full bg-black/40">
            <flux:icon.arrow-path class="size-5 animate-spin text-white" />
        </div>
    </div>
    <div class="min-w-0 flex-1 space-y-2">
        <flux:input type="file" wire:model="photo" label="Profile picture" accept="image/png,image/jpeg,image/webp,image/gif"
            description="Shown on your website. A square photo of their face works best. Up to 4 MB." />
        @if ($preview)
            <flux:button size="xs" variant="ghost" wire:click="clearPhoto">Don't use this picture</flux:button>
        @elseif (($canRemove ?? false) && ($currentUrl ?? null))
            <flux:button size="xs" variant="ghost" wire:click="removePhoto" wire:confirm="Remove this profile picture?">Remove picture</flux:button>
        @endif
    </div>
</div>
