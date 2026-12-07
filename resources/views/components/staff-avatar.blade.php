{{-- A team member's picture, or their initials on their colour (also if the picture fails to load). --}}
@props(['staff', 'color' => null])

@php($url = $staff->avatarUrl())
<span {{ $attributes->merge(['class' => 'relative inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full font-semibold text-white']) }}
    style="background: {{ $color ?? $staff->color }}" @if ($url) x-data="{ broken: false }" @endif>
    <span @if ($url) x-show="broken" x-cloak @endif>{{ $staff->initials() }}</span>
    @if ($url)
        <img src="{{ $url }}" alt="" class="absolute inset-0 size-full object-cover" x-show="! broken" x-on:error="broken = true" />
    @endif
</span>
