@props(['rating' => 0, 'size' => 'size-4'])
{{-- Five stars, filled to the rating (halves rounded to the nearest half star). --}}
@php($value = round(((float) $rating) * 2) / 2)
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-0.5']) }} role="img" aria-label="{{ rtrim(rtrim(number_format((float) $rating, 1), '0'), '.') }} out of 5 stars">
    @foreach (range(1, 5) as $n)
        @php($fill = $value >= $n ? 100 : ($value >= $n - 0.5 ? 50 : 0))
        <span class="relative inline-block {{ $size }}" aria-hidden="true">
            <svg viewBox="0 0 24 24" class="absolute inset-0 size-full text-zinc-300 dark:text-zinc-600"><path fill="currentColor" d="M12 2.5l2.9 6.1 6.6.8-4.9 4.5 1.3 6.6L12 17.2l-5.9 3.3 1.3-6.6-4.9-4.5 6.6-.8z" /></svg>
            @if ($fill)
                <span class="absolute inset-y-0 left-0 overflow-hidden" style="width: {{ $fill }}%">
                    <svg viewBox="0 0 24 24" class="{{ $size }} text-amber-400"><path fill="currentColor" d="M12 2.5l2.9 6.1 6.6.8-4.9 4.5 1.3 6.6L12 17.2l-5.9 3.3 1.3-6.6-4.9-4.5 6.6-.8z" /></svg>
                </span>
            @endif
        </span>
    @endforeach
</span>
