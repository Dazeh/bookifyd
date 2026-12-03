<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

{{-- Shop websites pass $fullTitle so the platform name isn't appended. --}}
<title>{{ $fullTitle ?? (isset($title) ? $title.' · '.config('app.name') : config('app.name')) }}</title>

<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

@vite(['resources/css/app.css', 'resources/js/app.js'])
{{-- Shop websites pass appearance=false: their template decides light or dark, not the visitor's setting. --}}
@if ($appearance ?? true)
    @fluxAppearance
@else
    {{-- The page sets its own light/dark look (a shop site's template). Without this Flux would
         fall back to clearing the saved appearance, resetting the main site's setting. --}}
    <script>window.Flux = { applyAppearance() { document.documentElement.classList.toggle('dark', @js($dark ?? false)) } }</script>
    <style>:root.dark { color-scheme: dark; }</style>
@endif
