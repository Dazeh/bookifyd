{{--
    The platform's logo (public/logo.svg), drawn inline. As in the brand lockup, the four-row icon
    stays Bookifyd Purple and the wordmark takes the text colour around it: Plum Ink on light
    backgrounds, white on dark. `mono` draws the whole thing in the text colour instead (for
    purple backgrounds, and "Powered by" on shop websites). Size it with a height class,
    e.g. <x-brand-logo class="h-7" />.
--}}
@props(['mono' => false])
@php
    static $svgs = [];
    $svg = $svgs[$mono ? 'mono' : 'lockup'] ??= (function () use ($mono) {
        $raw = (string) @file_get_contents(public_path('logo.svg'));

        $raw = preg_replace(['/<\?xml.*?\?>/s', '/<!DOCTYPE.*?>/s'], '', $raw);          // not allowed inside HTML
        $raw = $mono
            ? preg_replace('/fill:\s*rgb\([^)]*\)/', 'fill:currentColor', $raw)          // everything follows the text colour
            : preg_replace('/fill:\s*rgb\(\s*32\s*,\s*21\s*,\s*33\s*\)/', 'fill:currentColor', $raw);   // just the Plum Ink wordmark
        $raw = preg_replace('/<svg\b([^>]*?)\s(width|height)="100%"/', '<svg$1', $raw);  // size comes from the class
        $raw = preg_replace('/<svg\b([^>]*?)\s(width|height)="100%"/', '<svg$1', $raw);

        return trim($raw);
    })();
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center [&>svg]:h-full [&>svg]:w-auto']) }} role="img" aria-label="{{ config('app.name') }}">
    {!! $svg ?: e(config('app.name')) !!}
</span>
