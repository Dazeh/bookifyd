{{--
    The homepage hero: the diary on a laptop, a client booking on their phone, and the booking arriving.
    One SVG, so it scales as a whole and stays sharp. Text inherits the page's font.
--}}
@php
    $ink = '#201521';
    $brand = '#824c9c';
    $team = [['Dan', '#824c9c', '#efe5f3'], ['Ella', '#0f9f8f', '#dcf2ef']];
    // [column, start hour, length in hours, time, client, service, new?]
    $blocks = [
        [0, 9.0, 0.75, '09:00', 'Jamie R.', 'Skin fade', false],
        [1, 9.25, 0.5, '09:15', 'Chris M.', 'Beard trim', false],
        [0, 10.5, 0.75, '10:30', 'Alex P.', 'Skin fade', true],
        [1, 10.0, 1.0, '10:00', 'Sam K.', 'Cut & colour', false],
        [0, 12.0, 0.5, '12:00', 'Jordan T.', 'Hot towel shave', false],
        [1, 11.5, 0.75, '11:30', 'Riley B.', 'Classic cut', false],
    ];
    $hourPx = 46;
    $gridTop = 170;
    $columns = [[222, 196], [418, 196]];   // [x, width]
    $host = parse_url(config('app.url'), PHP_URL_HOST) ?: 'bookifyd.com';
@endphp
<svg {{ $attributes->merge(['class' => 'h-auto w-full overflow-visible']) }} viewBox="0 0 660 470" role="img"
    aria-label="The {{ config('app.name') }} diary on a laptop, showing today's bookings for Dan and Ella, with a client booking 10:30 on their phone">
    <defs>
        <filter id="hero-shadow" x="-40%" y="-40%" width="180%" height="200%">
            <feDropShadow dx="0" dy="14" stdDeviation="16" flood-color="{{ $brand }}" flood-opacity="0.2" />
        </filter>
        <filter id="hero-shadow-sm" x="-40%" y="-80%" width="180%" height="300%">
            <feDropShadow dx="0" dy="6" stdDeviation="8" flood-color="{{ $brand }}" flood-opacity="0.18" />
        </filter>
        <clipPath id="hero-window"><rect x="44" y="12" width="600" height="388" rx="14" /></clipPath>
        <clipPath id="hero-screen"><rect x="6" y="6" width="142" height="284" rx="20" /></clipPath>
    </defs>

    {{-- ===== Laptop: the dashboard ===== --}}
    <g filter="url(#hero-shadow)">
        <rect x="44" y="12" width="600" height="388" rx="14" fill="#fff" />
    </g>
    <g clip-path="url(#hero-window)">
        {{-- Browser bar --}}
        <rect x="44" y="12" width="600" height="30" fill="#f7f5f8" />
        <line x1="44" y1="42" x2="644" y2="42" stroke="{{ $ink }}" stroke-opacity="0.08" />
        <circle cx="62" cy="27" r="4" fill="#fca5a5" /><circle cx="76" cy="27" r="4" fill="#fcd34d" /><circle cx="90" cy="27" r="4" fill="#6ee7b7" />
        <rect x="108" y="18" width="210" height="18" rx="5" fill="#fff" stroke="{{ $ink }}" stroke-opacity="0.06" />
        <text x="118" y="30.5" font-size="11.0" fill="{{ $ink }}" fill-opacity="0.5">{{ $host }}/dashboard</text>

        {{-- Sidebar --}}
        <rect x="44" y="42" width="132" height="358" fill="{{ $ink }}" />
        <g transform="translate(60 56) scale(0.15)" fill="#c9a8d9">
            <circle cx="8" cy="10" r="7" /><rect x="22" y="3" width="80" height="14" rx="7" />
            <circle cx="20" cy="37" r="7" /><rect x="34" y="30" width="96" height="14" rx="7" />
            <circle cx="8" cy="63" r="7" /><rect x="22" y="56" width="80" height="14" rx="7" />
            <circle cx="20" cy="90" r="7" /><rect x="34" y="83" width="96" height="14" rx="7" />
        </g>
        <text x="60" y="94" font-size="9.0" font-weight="600" letter-spacing="0.8" fill="#fff" fill-opacity="0.4">DIARY</text>
        @foreach (['Today', 'Calendar', 'Bookings', 'Clients'] as $i => $label)
            @php $y = 102 + $i * 22; @endphp
            @if ($i === 0)
                <rect x="52" y="{{ $y }}" width="116" height="19" rx="5" fill="{{ $brand }}" fill-opacity="0.55" />
            @endif
            <rect x="61" y="{{ $y + 6 }}" width="7" height="7" rx="2" fill="none" stroke="#fff" stroke-opacity="{{ $i === 0 ? 1 : 0.7 }}" stroke-width="1.2" />
            <text x="76" y="{{ $y + 13 }}" font-size="11.5" font-weight="{{ $i === 0 ? 600 : 400 }}" fill="#fff" fill-opacity="{{ $i === 0 ? 1 : 0.8 }}">{{ $label }}</text>
        @endforeach
        <text x="60" y="206" font-size="9.0" font-weight="600" letter-spacing="0.8" fill="#fff" fill-opacity="0.4">BUSINESS</text>
        @foreach (['Insights', 'Reviews', 'Services', 'Website', 'Settings'] as $i => $label)
            @php $y = 214 + $i * 22; @endphp
            <rect x="61" y="{{ $y + 6 }}" width="7" height="7" rx="2" fill="none" stroke="#fff" stroke-opacity="0.7" stroke-width="1.2" />
            <text x="76" y="{{ $y + 13 }}" font-size="11.5" fill="#fff" fill-opacity="0.8">{{ $label }}</text>
        @endforeach

        {{-- Today --}}
        <text x="192" y="70" font-size="17.0" font-weight="700" fill="{{ $ink }}">Today</text>
        <text x="192" y="84" font-size="11.0" fill="{{ $ink }}" fill-opacity="0.5">Wednesday 8 January</text>
        <rect x="540" y="60" width="86" height="20" rx="5" fill="{{ $ink }}" />
        <text x="583" y="73.5" font-size="10.5" font-weight="600" fill="#fff" text-anchor="middle">+ New booking</text>

        @foreach ([['Bookings', '6'], ['Takings', '£164'], ['New clients', '2']] as $i => [$label, $value])
            @php $x = 192 + $i * 146; @endphp
            <rect x="{{ $x }}" y="96" width="138" height="42" rx="8" fill="#fff" stroke="{{ $ink }}" stroke-opacity="0.1" />
            <text x="{{ $x + 10 }}" y="112" font-size="10.5" fill="{{ $ink }}" fill-opacity="0.5">{{ $label }}</text>
            <text x="{{ $x + 10 }}" y="131" font-size="17.0" font-weight="700" fill="{{ $ink }}">{{ $value }}</text>
        @endforeach

        {{-- The day, a column for each person --}}
        @foreach ([9, 10, 11, 12] as $i => $h)
            @php $y = $gridTop + $i * $hourPx; @endphp
            <text x="192" y="{{ $y + 9 }}" font-size="10.5" fill="{{ $ink }}" fill-opacity="0.4">{{ $h }}:00</text>
            <line x1="222" y1="{{ $y }}" x2="614" y2="{{ $y }}" stroke="{{ $ink }}" stroke-opacity="0.06" />
        @endforeach
        @foreach ($team as $c => [$name, $colour])
            @php [$cx, $cw] = $columns[$c]; @endphp
            <line x1="{{ $cx }}" y1="150" x2="{{ $cx }}" y2="400" stroke="{{ $ink }}" stroke-opacity="0.08" />
            <circle cx="{{ $cx + 10 }}" cy="159" r="3" fill="{{ $colour }}" />
            <text x="{{ $cx + 18 }}" y="162" font-size="11.0" font-weight="600" fill="{{ $ink }}">{{ $name }}</text>
        @endforeach
        @foreach ($blocks as [$c, $start, $length, $time, $client, $service, $new])
            @php
                [$cx, $cw] = $columns[$c];
                [, $colour, $tint] = $team[$c];
                $by = $gridTop + ($start - 9) * $hourPx + 1;
                $bh = $length * $hourPx - 2;
            @endphp
            @if ($new)
                <rect x="{{ $cx + 2 }}" y="{{ $by - 2 }}" width="{{ $cw - 8 }}" height="{{ $bh + 4 }}" rx="7" fill="none" stroke="{{ $brand }}" stroke-width="1.5" />
            @endif
            <rect x="{{ $cx + 4 }}" y="{{ $by }}" width="{{ $cw - 12 }}" height="{{ $bh }}" rx="5" fill="{{ $tint }}" />
            <rect x="{{ $cx + 4 }}" y="{{ $by }}" width="3" height="{{ $bh }}" rx="1.5" fill="{{ $colour }}" />
            <text x="{{ $cx + 13 }}" y="{{ $by + 13 }}" font-size="10.5" font-weight="700" fill="{{ $ink }}">{{ $time }} {{ $client }}</text>
            @if ($bh > 28)
                <text x="{{ $cx + 13 }}" y="{{ $by + 26 }}" font-size="10.0" fill="{{ $ink }}" fill-opacity="0.6">{{ $service }}</text>
            @endif
        @endforeach
    </g>

    {{-- ===== Phone: a client choosing a time on the shop's own booking page ===== --}}
    <g transform="translate(4 168) rotate(-3 77 148)">
        <g filter="url(#hero-shadow)"><rect width="154" height="296" rx="26" fill="{{ $ink }}" /></g>
        <rect x="6" y="6" width="142" height="284" rx="20" fill="#fff" />
        <g clip-path="url(#hero-screen)">
            <rect x="60" y="11" width="34" height="4" rx="2" fill="{{ $ink }}" fill-opacity="0.15" />
            {{-- Shop header --}}
            <circle cx="24" cy="33" r="9" fill="{{ $ink }}" />
            <text x="24" y="35.5" font-size="8.5" font-weight="700" fill="#fff" text-anchor="middle">DB</text>
            <text x="38" y="36" font-size="11.0" font-weight="700" fill="{{ $ink }}">Dan's Barbers</text>
            <rect x="112" y="26" width="28" height="14" rx="7" fill="{{ $ink }}" />
            <text x="126" y="35.5" font-size="8.5" font-weight="600" fill="#fff" text-anchor="middle">Book</text>
            <line x1="6" y1="50" x2="148" y2="50" stroke="{{ $ink }}" stroke-opacity="0.08" />

            <text x="16" y="68" font-size="13.0" font-weight="700" fill="{{ $ink }}">Pick a time</text>
            <text x="16" y="80" font-size="9.0" fill="{{ $ink }}" fill-opacity="0.5">Skin fade · 45 min · £22</text>

            @foreach ([['TUE', 7], ['WED', 8], ['THU', 9], ['FRI', 10], ['SAT', 11]] as $i => [$dow, $d])
                @php $x = 16 + $i * 25; @endphp
                <rect x="{{ $x }}" y="90" width="22" height="30" rx="5" fill="{{ $d === 8 ? $ink : '#fff' }}" stroke="{{ $ink }}" stroke-opacity="{{ $d === 8 ? 1 : 0.12 }}" />
                <text x="{{ $x + 11 }}" y="100" font-size="7.0" fill="{{ $d === 8 ? '#fff' : $ink }}" fill-opacity="0.7" text-anchor="middle">{{ $dow }}</text>
                <text x="{{ $x + 11 }}" y="113" font-size="12.5" font-weight="700" fill="{{ $d === 8 ? '#fff' : $ink }}" text-anchor="middle">{{ $d }}</text>
            @endforeach

            <text x="16" y="136" font-size="8.5" font-weight="600" fill="{{ $ink }}" fill-opacity="0.5">Morning</text>
            @foreach (['09:45', '10:30', '11:15', '13:00', '14:30', '15:15'] as $i => $t)
                @php $x = 16 + ($i % 3) * 41; @endphp
                @php $y = 142 + intdiv($i, 3) * 24; @endphp
                <rect x="{{ $x }}" y="{{ $y }}" width="38" height="19" rx="5" fill="{{ $t === '10:30' ? $brand : '#fff' }}" stroke="{{ $t === '10:30' ? $brand : $ink }}" stroke-opacity="{{ $t === '10:30' ? 1 : 0.12 }}" />
                <text x="{{ $x + 19 }}" y="{{ $y + 12.5 }}" font-size="10.0" font-weight="600" fill="{{ $t === '10:30' ? '#fff' : $ink }}" text-anchor="middle">{{ $t }}</text>
            @endforeach

            <text x="16" y="210" font-size="8.5" font-weight="600" fill="{{ $ink }}" fill-opacity="0.5">With</text>
            <circle cx="22" cy="225" r="6" fill="{{ $team[0][1] }}" />
            <text x="33" y="228" font-size="10.0" font-weight="600" fill="{{ $ink }}">Dan</text>

            <rect x="16" y="246" width="122" height="24" rx="7" fill="{{ $brand }}" />
            <text x="77" y="261" font-size="10.5" font-weight="700" fill="#fff" text-anchor="middle">Book · £5 deposit</text>
        </g>
    </g>

    {{-- ===== The booking arriving ===== --}}
    <g transform="translate(436 366) rotate(1.5 100 27)">
        <g filter="url(#hero-shadow-sm)"><rect width="206" height="54" rx="15" fill="#fff" /></g>
        <rect width="206" height="54" rx="15" fill="none" stroke="{{ $ink }}" stroke-opacity="0.05" />
        <circle cx="28" cy="27" r="14" fill="{{ $brand }}" />
        <path d="M21.5 27.5l4.5 4.5 8.5-9" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" />
        <text x="52" y="24" font-size="14.5" font-weight="700" fill="{{ $ink }}">New booking · 10:30</text>
        <text x="52" y="39" font-size="12.5" fill="{{ $ink }}" fill-opacity="0.6">Alex P. · £5 deposit paid</text>
    </g>
</svg>
