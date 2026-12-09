{{--
    The homepage's "For businesses" picture: the website builder, with its sections on the left,
    the live preview of a shop's site on the right, and the style card picking its colours.
    One SVG, so it scales as a whole. Text inherits the page's font.
--}}
@php
    $ink = '#201521';
    $brand = '#824c9c';
    $muted = '#71717a';
    $line = '#e4e4e7';
    $sections = [['Header banner', true], ['About', false], ['Services & booking', false], ['Team', false], ['Reviews', false], ['Location & hours', false], ['Booking banner', false]];
    $services = [['Beard trim', '20min', '£12'], ['Haircut', '30min', '£18'], ['Skin fade', '45min', '£22']];
    // The Modern template in the brand's plum, as a shop's site really looks with it (see ShopSite::TEMPLATES['modern']).
    $heading = "'Instrument Sans', sans-serif";
    $modern = ['bg' => '#ffffff', 'alt' => '#fafafa', 'text' => '#18181b', 'muted' => '#71717a', 'border' => '#e4e4e7'];
@endphp
{{-- The Modern template's heading font, for the preview's headings --}}
<link rel="stylesheet" href="https://fonts.bunny.net/css?family=instrument-sans:600,700&display=swap">
<svg {{ $attributes->merge(['class' => 'h-auto w-full overflow-visible']) }} viewBox="0 0 580 494" role="img"
    aria-label="The website builder: a list of sections to edit on the left, and a live preview of Dan's Barbers' booking website on the right">
    <defs>
        <filter id="builder-shadow" x="-30%" y="-30%" width="160%" height="170%">
            <feDropShadow dx="0" dy="14" stdDeviation="16" flood-color="{{ $brand }}" flood-opacity="0.18" />
        </filter>
        <filter id="builder-shadow-sm" x="-40%" y="-40%" width="180%" height="200%">
            <feDropShadow dx="0" dy="6" stdDeviation="8" flood-color="{{ $brand }}" flood-opacity="0.2" />
        </filter>
        <clipPath id="builder-window"><rect x="10" y="10" width="560" height="420" rx="14" /></clipPath>
        <clipPath id="builder-stage"><rect x="214" y="76" width="344" height="342" rx="8" /></clipPath>
        {{-- The banner with no photo: the brand colour, darkening to the corner --}}
        <linearGradient id="builder-banner" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#4f2c5c" /><stop offset="0.6" stop-color="#3a2142" /><stop offset="1" stop-color="#1f141f" />
        </linearGradient>
    </defs>

    <g filter="url(#builder-shadow)"><rect x="10" y="10" width="560" height="420" rx="14" fill="#fff" /></g>
    <g clip-path="url(#builder-window)">
        {{-- Top bar --}}
        <rect x="10" y="10" width="560" height="44" fill="#fff" />
        <line x1="10" y1="54" x2="570" y2="54" stroke="{{ $line }}" />
        <circle cx="28" cy="32" r="4" fill="#fca5a5" /><circle cx="42" cy="32" r="4" fill="#fcd34d" /><circle cx="56" cy="32" r="4" fill="#6ee7b7" />
        <text x="74" y="30" font-size="13.0" font-weight="700" fill="{{ $ink }}">Website</text>
        <text x="74" y="43" font-size="9.0" fill="#d97706">Unpublished changes</text>
        <rect x="440" y="22" width="52" height="20" rx="6" fill="#fff" stroke="{{ $line }}" />
        <text x="466" y="35.5" font-size="9.5" font-weight="600" fill="{{ $ink }}" text-anchor="middle">History</text>
        <rect x="500" y="22" width="56" height="20" rx="6" fill="{{ $ink }}" />
        <text x="528" y="35.5" font-size="9.5" font-weight="700" fill="#fff" text-anchor="middle">Publish</text>

        {{-- Editor: tabs and sections --}}
        <rect x="22" y="66" width="180" height="24" rx="7" fill="#f4f4f5" />
        @foreach (['Sections', 'Style', 'Sharing'] as $i => $tab)
            @php $tx = 25 + $i * 59; @endphp
            @if ($i === 0)<rect x="{{ $tx }}" y="69" width="56" height="18" rx="5" fill="#fff" stroke="{{ $line }}" />@endif
            <text x="{{ $tx + 28 }}" y="81" font-size="9.5" font-weight="{{ $i === 0 ? 700 : 500 }}" fill="{{ $i === 0 ? $ink : $muted }}" text-anchor="middle">{{ $tab }}</text>
        @endforeach

        @foreach ($sections as $i => [$label, $open])
            @php $sy = 100 + $i * 34; @endphp
            <rect x="22" y="{{ $sy }}" width="180" height="28" rx="7" fill="{{ $open ? '#f6f1f8' : '#fff' }}" stroke="{{ $open ? $brand : $line }}" stroke-width="{{ $open ? 1.5 : 1 }}" />
            @foreach ([0, 1, 2] as $r)
                <circle cx="31" cy="{{ $sy + 9 + $r * 5 }}" r="1.1" fill="#a1a1aa" /><circle cx="35" cy="{{ $sy + 9 + $r * 5 }}" r="1.1" fill="#a1a1aa" />
            @endforeach
            <rect x="42" y="{{ $sy + 7 }}" width="14" height="14" rx="4" fill="{{ $open ? $brand : '#f4f4f5' }}" />
            <rect x="46" y="{{ $sy + 11 }}" width="6" height="6" rx="1.5" fill="none" stroke="{{ $open ? '#fff' : '#a1a1aa' }}" stroke-width="1.1" />
            <text x="63" y="{{ $sy + 17.5 }}" font-size="10.0" font-weight="{{ $open ? 700 : 500 }}" fill="{{ $ink }}">{{ $label }}</text>
            {{-- eye --}}
            <path d="M178 {{ $sy + 14 }}q6-6 12 0q-6 6-12 0z" fill="none" stroke="#a1a1aa" stroke-width="1" />
            <circle cx="184" cy="{{ $sy + 14 }}" r="1.6" fill="#a1a1aa" />
        @endforeach
        <rect x="22" y="342" width="180" height="26" rx="7" fill="#fff" stroke="{{ $line }}" stroke-dasharray="3 3" />
        <text x="112" y="358.5" font-size="10.0" font-weight="600" fill="{{ $ink }}" text-anchor="middle">+  Add a section</text>

        {{-- Preview stage --}}
        <text x="214" y="70" font-size="8.5" fill="{{ $muted }}">Preview · click a section to edit it</text>
        <rect x="514" y="61" width="16" height="12" rx="3" fill="#f4f4f5" />
        <rect x="518" y="64" width="8" height="5" rx="1" fill="none" stroke="{{ $ink }}" stroke-width="0.9" />
        <rect x="538" y="64" width="5" height="8" rx="1" fill="none" stroke="#a1a1aa" stroke-width="0.9" />
        <rect x="214" y="76" width="344" height="342" rx="8" fill="#f4f4f5" />
        <g clip-path="url(#builder-stage)">
            {{-- Dan's Barbers in the Modern template, with the brand's plum --}}
            <rect x="214" y="76" width="344" height="342" fill="{{ $modern['bg'] }}" />

            {{-- Top bar --}}
            <circle cx="229" cy="88" r="7.5" fill="{{ $brand }}" />
            <text x="229" y="90" font-size="5.5" font-weight="700" fill="#fff" text-anchor="middle">DB</text>
            <text x="241" y="91" font-size="8" font-weight="600" fill="{{ $modern['text'] }}">Dan's Barbers</text>
            @foreach ([['About', 302], ['Services', 324], ['Team', 351], ['Visit us', 371]] as [$nav, $nx])
                <text x="{{ $nx }}" y="90.5" font-size="6" fill="{{ $modern['muted'] }}">{{ $nav }}</text>
            @endforeach
            <text x="474" y="90.5" font-size="6" fill="{{ $modern['muted'] }}">Log in</text>
            <rect x="496" y="80" width="54" height="16" rx="8" fill="{{ $brand }}" />
            <text x="523" y="90.5" font-size="6.5" font-weight="600" fill="#fff" text-anchor="middle">Book now</text>
            <line x1="214" y1="100" x2="558" y2="100" stroke="{{ $modern['border'] }}" />

            {{-- Header banner: the brand colour, darkening to the corner, as it is before a photo goes in --}}
            <rect x="214" y="100" width="344" height="124" fill="url(#builder-banner)" />
            <text x="222" y="146" font-size="6" font-weight="600" letter-spacing="1" fill="#fff" fill-opacity="0.75">BARBERSHOP · NEWRY</text>
            <text x="221" y="173" font-family="{{ $heading }}" font-size="25" font-weight="700" letter-spacing="-0.5" fill="#fff">Dan's Barbers</text>
            <rect x="222" y="184" width="64" height="17" rx="8.5" fill="#fff" />
            <text x="254" y="195" font-size="5.5" font-weight="600" fill="{{ $modern['text'] }}" text-anchor="middle">Book an appointment</text>
            <rect x="291" y="184.5" width="48" height="16" rx="8" fill="none" stroke="#fff" stroke-opacity="0.6" />
            <text x="315" y="195" font-size="5.5" font-weight="600" fill="#fff" text-anchor="middle">Get directions</text>

            {{-- About --}}
            <text x="386" y="246" font-family="{{ $heading }}" font-size="11" font-weight="700" fill="{{ $modern['text'] }}" text-anchor="middle">About us</text>
            <text x="386" y="258" font-size="6.5" fill="{{ $modern['muted'] }}" text-anchor="middle">Skin fades, beard trims and hot towel shaves</text>

            {{-- Services & prices --}}
            <rect x="214" y="270" width="344" height="124" fill="{{ $modern['alt'] }}" />
            <text x="386" y="290" font-family="{{ $heading }}" font-size="11" font-weight="700" fill="{{ $modern['text'] }}" text-anchor="middle">Services &amp; prices</text>
            <text x="386" y="300" font-size="6" fill="{{ $modern['muted'] }}" text-anchor="middle">Choose a service to see available times.</text>
            <text x="244" y="313" font-size="5.5" font-weight="600" letter-spacing="1" fill="{{ $modern['muted'] }}">SERVICES</text>
            <rect x="244" y="317" width="284" height="72" rx="6" fill="#fff" stroke="{{ $modern['border'] }}" />
            @foreach ($services as $i => [$name, $length, $price])
                @php $vy = 317 + $i * 24; @endphp
                @if ($i)<line x1="244" y1="{{ $vy }}" x2="528" y2="{{ $vy }}" stroke="{{ $modern['border'] }}" />@endif
                <text x="252" y="{{ $vy + 11 }}" font-size="7" font-weight="500" fill="{{ $modern['text'] }}">{{ $name }}</text>
                <text x="252" y="{{ $vy + 19.5 }}" font-size="5.5" fill="{{ $modern['muted'] }}">{{ $length }}</text>
                <text x="492" y="{{ $vy + 14.5 }}" font-size="7" font-weight="600" fill="{{ $modern['text'] }}" text-anchor="end">{{ $price }}</text>
                <rect x="497" y="{{ $vy + 7 }}" width="24" height="11" rx="5.5" fill="{{ $brand }}" />
                <text x="509" y="{{ $vy + 14.5 }}" font-size="5.5" font-weight="600" fill="#fff" text-anchor="middle">Book</text>
            @endforeach

            {{-- Meet the team, running off the bottom --}}
            <text x="386" y="412" font-family="{{ $heading }}" font-size="11" font-weight="700" fill="{{ $modern['text'] }}" text-anchor="middle">Meet the team</text>

            {{-- The section being edited, outlined in the preview --}}
            <rect x="215.5" y="101" width="341" height="122" fill="none" stroke="{{ $brand }}" stroke-width="2" />
            <rect x="215.5" y="101" width="70" height="15" fill="{{ $brand }}" />
            <text x="250.5" y="111.5" font-size="8.5" font-weight="700" fill="#fff" text-anchor="middle">Header banner</text>
        </g>
    </g>

    {{-- The preview's frame --}}
    <rect x="214" y="76" width="344" height="342" rx="8" fill="none" stroke="{{ $line }}" />

    {{-- The style card: colours and templates --}}
    <g transform="translate(-4 392) rotate(-2 90 45)">
        <g filter="url(#builder-shadow-sm)"><rect width="176" height="94" rx="14" fill="#fff" /></g>
        <rect width="176" height="94" rx="14" fill="none" stroke="{{ $ink }}" stroke-opacity="0.05" />
        <text x="14" y="21" font-size="10.0" font-weight="700" fill="{{ $ink }}">Brand colour</text>
        @foreach ([$brand, $ink, '#6c3d83', '#c9a8d9', '#f6f1f8'] as $i => $colour)
            @php $cx = 24 + $i * 26; @endphp
            @if ($i === 0)<circle cx="{{ $cx }}" cy="38" r="11" fill="none" stroke="{{ $ink }}" stroke-width="1.5" />@endif
            <circle cx="{{ $cx }}" cy="38" r="8" fill="{{ $colour }}" @if ($colour === '#f6f1f8') stroke="#e4e4e7" @endif />
        @endforeach
        <text x="14" y="64" font-size="10.0" font-weight="700" fill="{{ $ink }}">Template</text>
        @foreach (['Modern', 'Classic', 'Bold'] as $i => $template)
            @php $tx = 14 + $i * 52; @endphp
            <rect x="{{ $tx }}" y="70" width="48" height="16" rx="8" fill="{{ $i === 0 ? $ink : '#fff' }}" stroke="{{ $i === 0 ? $ink : $line }}" />
            <text x="{{ $tx + 24 }}" y="80.5" font-size="8.5" font-weight="600" fill="{{ $i === 0 ? '#fff' : $ink }}" text-anchor="middle">{{ $template }}</text>
        @endforeach
    </g>
</svg>
