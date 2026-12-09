{{-- Profile picture picker (see App\Livewire\Concerns\EditsStaffProfile).
     Needs $photo; optional $currentUrl (saved picture), $initials, $color, $canRemove. --}}
@php
    $preview = $photo?->isPreviewable() ? $photo->temporaryUrl() : null;
    $shown = $preview ?? ($currentUrl ?? null);
@endphp

<div x-data="photoCropper($wire, 'photo')">
<div class="flex items-center gap-4" x-show="! open">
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
        <flux:field>
            <flux:label>Profile picture</flux:label>
            <flux:description>Shown on your website. You can crop it after choosing. Up to 4 MB.</flux:description>
            <div>
                <flux:button size="sm" icon="photo" x-on:click="$refs.file.click()" x-bind:disabled="busy">{{ $shown ? 'Choose a new picture' : 'Choose a picture' }}</flux:button>
            </div>
            <input type="file" x-ref="file" class="hidden" accept="image/png,image/jpeg,image/webp,image/gif" x-on:change="pick($event)" />
            <flux:error name="photo" />
        </flux:field>
        @if ($preview)
            <flux:button size="xs" variant="ghost" wire:click="clearPhoto">Don't use this picture</flux:button>
        @elseif (($canRemove ?? false) && ($currentUrl ?? null))
            <flux:button size="xs" variant="ghost" wire:click="removePhoto" wire:confirm="Remove this profile picture?">Remove picture</flux:button>
        @endif
    </div>
</div>

{{-- Crop step: drag to move, slide (or scroll) to zoom. --}}
<div x-show="open" x-cloak class="space-y-3">
    <flux:label>Crop the picture</flux:label>
    <div x-ref="frame" class="relative mx-auto aspect-square w-full max-w-64 touch-none select-none overflow-hidden rounded-xl bg-zinc-900"
        x-on:pointerdown.prevent="down($event)" x-on:pointermove="move($event)" x-on:pointerup="up()" x-on:pointercancel="up()"
        x-on:wheel.prevent="wheel($event)" x-bind:class="drag ? 'cursor-grabbing' : 'cursor-grab'">
        <img x-ref="image" x-bind:src="src" x-bind:style="imgStyle" alt="" draggable="false" class="pointer-events-none absolute max-w-none" />
        {{-- Darken everything outside the round frame the website shows. --}}
        <div class="pointer-events-none absolute inset-0 rounded-full shadow-[0_0_0_999px_rgba(0,0,0,0.55)] ring-2 ring-white/80"></div>
    </div>
    <div class="mx-auto flex max-w-64 items-center gap-3">
        <flux:icon.magnifying-glass-minus class="size-4 shrink-0 text-zinc-400" />
        <input type="range" min="1" max="4" step="0.01" x-bind:value="zoom" x-on:input="setZoom($event.target.value)" aria-label="Zoom" class="w-full accent-zinc-800 dark:accent-white" />
        <flux:icon.magnifying-glass-plus class="size-4 shrink-0 text-zinc-400" />
    </div>
    <div class="flex justify-center gap-2">
        <flux:button size="sm" variant="ghost" x-on:click="cancel()" x-bind:disabled="busy">Cancel</flux:button>
        <flux:button size="sm" variant="primary" x-on:click="save()" x-bind:disabled="busy">
            <span x-show="! busy">Use this crop</span><span x-show="busy" x-cloak>Uploading…</span>
        </flux:button>
    </div>
</div>
</div>
