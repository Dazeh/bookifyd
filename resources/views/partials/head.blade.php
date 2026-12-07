<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

{{-- Shop websites pass $fullTitle so the platform name isn't appended. --}}
<title>{{ $fullTitle ?? (isset($title) ? $title.' · '.config('app.name') : config('app.name')) }}</title>

{{-- The platform's favicon. A shop website with its own logo uses that instead (layouts/shop). --}}
@unless ($ownFavicon ?? false)
    <link rel="icon" href="/favicon.svg" type="image/svg+xml" />
    <link rel="icon" href="/favicon-32.png" type="image/png" sizes="32x32" />
    <link rel="icon" href="/favicon.ico" sizes="48x48" />
@endunless

<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800" rel="stylesheet" />

@vite(['resources/css/app.css', 'resources/js/app.js'])
{{-- Shop websites pass appearance=false: their template decides light or dark, not the visitor's setting. --}}
@if ($appearance ?? true)
    {{-- Like @fluxAppearance, but light unless the person has picked Dark or System. Flux saves
         "system" by deleting the setting (and treats no setting as system), so here "system" is
         saved explicitly and no setting means light. Flux's JS reads the same key, so the
         Appearance page shows the right choice. --}}
    <style>:root.dark { color-scheme: dark; }</style>
    <script>
        window.Flux = {
            applyAppearance(appearance) {
                const persist = (value) => { try { localStorage.setItem('flux.appearance', value) } catch {} }
                const dark = appearance === 'dark'
                    || (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);

                persist(['dark', 'system'].includes(appearance) ? appearance : 'light');
                document.documentElement.classList.toggle('dark', dark);
            },
        };

        (() => {
            const saved = () => { try { return localStorage.getItem('flux.appearance') } catch { return null } };
            window.Flux.applyAppearance(saved() || 'light');

            // On System, follow the device when it switches between light and dark.
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
                if (saved() === 'system') window.Flux.applyAppearance('system');
            });
        })();
    </script>
@else
    {{-- The page sets its own light/dark look (a shop site's template). Without this Flux would
         fall back to clearing the saved appearance, resetting the main site's setting. --}}
    <script>window.Flux = { applyAppearance() { document.documentElement.classList.toggle('dark', @js($dark ?? false)) } }</script>
    <style>:root.dark { color-scheme: dark; }</style>
@endif
