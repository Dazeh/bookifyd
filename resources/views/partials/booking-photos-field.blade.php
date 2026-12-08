{{-- Booking form: the client's photos (inspiration), when the shop allows them. See App\Support\BookingPhotos. --}}
@php($max = \App\Support\BookingPhotos::MAX)
<div
    x-data="{
        busy: false,
        async pick(event) {
            const files = [...event.target.files].slice(0, {{ $max - count($photos) }});
            event.target.value = '';
            if (! files.length) return;
            this.busy = true;
            const smaller = await Promise.all(files.map((file) => window.shrinkPhoto(file)));
            $wire.uploadMultiple('newPhotos', smaller, () => this.busy = false, () => this.busy = false);
        },
    }"
>
    <div class="text-sm font-medium">Photos (optional)</div>
    <p class="mt-1 text-sm text-(--site-muted)">
        Add up to {{ $max }}, like a look you'd love or a picture of your current style. Only {{ $shop->name }} will see them.
    </p>

    <div class="mt-3 flex flex-wrap gap-3">
        @foreach ($photos as $i => $photo)
            <div class="relative size-20" wire:key="photo-{{ $i }}-{{ $photo->getFilename() }}">
                @if ($photo->isPreviewable())
                    <img src="{{ $photo->temporaryUrl() }}" alt="Your photo {{ $i + 1 }}" class="size-20 rounded-(--site-radius) border border-(--site-border) object-cover" />
                @else
                    <div class="flex size-20 items-center justify-center rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-1 text-center text-[10px] break-all text-(--site-muted)">{{ Str::limit($photo->getClientOriginalName(), 30) }}</div>
                @endif
                <button type="button" wire:click="removePhoto({{ $i }})" aria-label="Remove photo {{ $i + 1 }}"
                    class="absolute -top-2 -right-2 flex size-6 items-center justify-center rounded-full bg-black/75 text-white shadow hover:bg-black">
                    <svg class="size-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" /></svg>
                </button>
            </div>
        @endforeach

        <div x-show="busy" x-cloak class="flex size-20 items-center justify-center rounded-(--site-radius) border border-(--site-border) text-(--site-muted)" role="status">
            <svg class="size-5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3" /><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" /></svg>
            <span class="sr-only">Adding your photos…</span>
        </div>

        @if (count($photos) < $max)
            <label x-show="! busy" class="flex size-20 cursor-pointer flex-col items-center justify-center gap-1 rounded-(--site-radius) border border-dashed border-(--site-border) text-(--site-muted) transition hover:border-(--brand) hover:text-(--site-text) focus-within:ring-2 focus-within:ring-(--brand)">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" /></svg>
                <span class="text-xs font-medium">{{ $photos ? 'Add more' : 'Add photos' }}</span>
                <input type="file" accept="image/*" multiple class="sr-only" x-on:change="pick($event)" aria-label="Add photos" />
            </label>
        @endif
    </div>

    @foreach (['newPhotos', 'newPhotos.*', 'photos', 'photos.*'] as $field)
        @error($field)
            <p class="mt-2 text-sm font-medium text-red-600">{{ $message }}</p>
        @enderror
    @endforeach
</div>
