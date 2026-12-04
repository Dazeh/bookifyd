{{--
    The platform's wordmark (public/logo.svg), drawn inline so it takes the text colour
    around it: dark on light backgrounds, light on dark ones. Size it with a height class,
    e.g. <x-brand-logo class="h-7" />.
--}}
@php
    $svg = once(function () {
        $raw = (string) @file_get_contents(public_path('logo.svg'));

        $raw = preg_replace(['/<\?xml.*?\?>/s', '/<!DOCTYPE.*?>/s'], '', $raw);          // not allowed inside HTML
        $raw = preg_replace('/fill:\s*rgb\([^)]*\)/', 'fill:currentColor', $raw);         // follow the text colour
        $raw = preg_replace('/<svg\b([^>]*?)\s(width|height)="100%"/', '<svg$1', $raw);  // size comes from the class
        $raw = preg_replace('/<svg\b([^>]*?)\s(width|height)="100%"/', '<svg$1', $raw);

        return trim($raw);
    });
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center [&>svg]:h-full [&>svg]:w-auto']) }} role="img" aria-label="{{ config('app.name') }}">
    {!! $svg ?: e(config('app.name')) !!}
</span>
