{{--
    Shared look for our friendly error pages (403, 419, 429, 500, 503).
    Deliberately standalone: no layout, database, Livewire or built CSS, so it still shows when those are what broke.

    @param string $title    browser tab title
    @param string $heading
    @param string $message
    @param array  $actions  [['label' => 'Try again', 'reload' => true, 'primary' => true], ['label' => 'Go to the homepage', 'href' => '/']]
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} – {{ config('app.name', 'Bookifyd') }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        :root { --brand: #824c9c; --brand-light: #c9a8d9; --ink: #201521; --mist: #f6f1f8; }
        * { box-sizing: border-box; }
        html, body { height: 100%; margin: 0; }
        body {
            display: flex; align-items: center; justify-content: center; padding: 24px;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            color: var(--ink); text-align: center;
            background: var(--mist) radial-gradient(40rem 24rem at 80% 0%, rgb(130 76 156 / 0.16), transparent);
        }
        main { max-width: 32rem; }
        svg { height: 72px; width: auto; color: var(--brand); }
        svg .row { animation: pulse 1.6s ease-in-out infinite; }
        svg .row:nth-child(2) { animation-delay: .2s; }
        svg .row:nth-child(3) { animation-delay: .4s; }
        svg .row:nth-child(4) { animation-delay: .6s; }
        @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: .35; } }
        @media (prefers-reduced-motion: reduce) { svg .row { animation: none; } }
        h1 { margin: 32px 0 0; font-size: clamp(2rem, 6vw, 2.75rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.1; }
        p { margin: 16px 0 0; font-size: 1.125rem; line-height: 1.6; color: rgb(32 21 33 / 0.7); }
        .actions { margin-top: 32px; display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; }
        .btn { display: inline-block; padding: 12px 20px; border-radius: 12px; font-size: .875rem; font-weight: 600; text-decoration: none; cursor: pointer; font-family: inherit; border: 1px solid transparent; }
        .btn-primary { background: var(--brand); color: #fff; }
        .btn-primary:hover { background: #6c3d83; }
        .btn-secondary { background: transparent; color: var(--ink); border-color: rgb(32 21 33 / 0.15); }
        .btn-secondary:hover { border-color: rgb(130 76 156 / 0.5); color: var(--brand); }
        @media (prefers-color-scheme: dark) {
            body { color: #fff; background: var(--ink) radial-gradient(40rem 24rem at 80% 0%, rgb(130 76 156 / 0.35), transparent); }
            svg { color: var(--brand-light); }
            p { color: rgb(255 255 255 / 0.7); }
            .btn-secondary { color: #fff; border-color: rgb(255 255 255 / 0.2); }
            .btn-secondary:hover { color: var(--brand-light); }
        }
    </style>
</head>
<body>
    <main>
        {{-- The logo's four rows, gently pulsing --}}
        <svg viewBox="0 0 140 100" fill="currentColor" aria-hidden="true">
            <g class="row"><circle cx="8" cy="10" r="7" /><rect x="22" y="3" width="80" height="14" rx="7" /></g>
            <g class="row"><circle cx="20" cy="37" r="7" /><rect x="34" y="30" width="96" height="14" rx="7" /></g>
            <g class="row"><circle cx="8" cy="63" r="7" /><rect x="22" y="56" width="80" height="14" rx="7" /></g>
            <g class="row"><circle cx="20" cy="90" r="7" /><rect x="34" y="83" width="96" height="14" rx="7" /></g>
        </svg>

        <h1>{{ $heading }}</h1>
        <p>{{ $message }}</p>

        <div class="actions">
            @foreach ($actions as $action)
                @if ($action['reload'] ?? false)
                    <button type="button" class="btn {{ ($action['primary'] ?? false) ? 'btn-primary' : 'btn-secondary' }}" onclick="location.reload()">{{ $action['label'] }}</button>
                @else
                    <a href="{{ $action['href'] }}" class="btn {{ ($action['primary'] ?? false) ? 'btn-primary' : 'btn-secondary' }}">{{ $action['label'] }}</a>
                @endif
            @endforeach
        </div>
    </main>
</body>
</html>
