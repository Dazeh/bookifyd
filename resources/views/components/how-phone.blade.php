{{--
    A phone for each "How it works" step on the homepage, cut off by the bottom of its card.
    1: adding the business, 2: its booking website, 3: sharing the link.
--}}
@props(['step' => 1])
@php
    $ink = '#201521';
    $brand = '#824c9c';
    $mist = '#f6f1f8';
    $id = 'how'.$step;
    $address = 'dans-barbers.'.(config('booking.shop_domain') ?: 'bookifyd.com');
    $menu = [['Haircut', '30 min', '£18'], ['Skin fade', '45 min', '£22'], ['Beard trim', '20 min', '£12'], ['Hot towel shave', '30 min', '£20']];
@endphp
<svg {{ $attributes->merge(['class' => 'h-auto w-full overflow-visible']) }} viewBox="0 0 220 236" aria-hidden="true">
    <defs>
        <filter id="{{ $id }}-shadow" x="-40%" y="-40%" width="180%" height="200%">
            <feDropShadow dx="0" dy="10" stdDeviation="12" flood-color="{{ $brand }}" flood-opacity="0.18" />
        </filter>
        <clipPath id="{{ $id }}-screen"><rect x="27" y="17" width="166" height="300" rx="22" /></clipPath>
        <linearGradient id="{{ $id }}-hero" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="{{ $brand }}" /><stop offset="1" stop-color="{{ $ink }}" />
        </linearGradient>
    </defs>

    {{-- The phone --}}
    <g filter="url(#{{ $id }}-shadow)"><rect x="20" y="10" width="180" height="320" rx="30" fill="{{ $ink }}" /></g>
    <rect x="27" y="17" width="166" height="300" rx="22" fill="#fff" />
    <g clip-path="url(#{{ $id }}-screen)">
        <rect x="90" y="23" width="40" height="5" rx="2.5" fill="{{ $ink }}" fill-opacity="0.15" />

        @if ($step === 1)
            <text x="39" y="50" font-size="12" font-weight="700" fill="{{ $ink }}">New business</text>

            <text x="39" y="68" font-size="7.5" font-weight="600" fill="{{ $ink }}" fill-opacity="0.55">Business name</text>
            <rect x="39" y="72" width="142" height="22" rx="6" fill="#fff" stroke="{{ $ink }}" stroke-opacity="0.15" />
            <text x="47" y="86.5" font-size="9" fill="{{ $ink }}">Dan's Barbers</text>
            <rect x="111" y="77" width="1" height="12" fill="{{ $brand }}" />

            <text x="39" y="110" font-size="7.5" font-weight="600" fill="{{ $ink }}" fill-opacity="0.55">Type of business</text>
            @foreach ([['Barber', 46], ['Hair salon', 54], ['Nails', 36]] as $i => [$label, $w])
                @php $x = 39 + [0, 50, 108][$i]; @endphp
                <rect x="{{ $x }}" y="115" width="{{ $w }}" height="19" rx="9.5" fill="{{ $i === 0 ? $ink : '#fff' }}" stroke="{{ $ink }}" stroke-opacity="{{ $i === 0 ? 1 : 0.15 }}" />
                <text x="{{ $x + $w / 2 }}" y="127.5" font-size="7.5" font-weight="600" fill="{{ $i === 0 ? '#fff' : $ink }}" text-anchor="middle">{{ $label }}</text>
            @endforeach

            <rect x="39" y="146" width="142" height="104" rx="8" fill="{{ $mist }}" />
            <text x="48" y="161" font-size="8" font-weight="700" fill="{{ $ink }}">Your starter menu</text>
            <text x="172" y="161" font-size="7" font-weight="600" fill="{{ $brand }}" text-anchor="end">Edit</text>
            @foreach ($menu as $i => [$name, $length, $price])
                @php $y = 170 + $i * 21; @endphp
                <rect x="45" y="{{ $y }}" width="130" height="18" rx="5" fill="#fff" />
                <text x="51" y="{{ $y + 12 }}" font-size="7.5" font-weight="600" fill="{{ $ink }}">{{ $name }}</text>
                <text x="128" y="{{ $y + 12 }}" font-size="6.5" fill="{{ $ink }}" fill-opacity="0.5" text-anchor="end">{{ $length }}</text>
                <text x="169" y="{{ $y + 12 }}" font-size="7.5" font-weight="700" fill="{{ $ink }}" text-anchor="end">{{ $price }}</text>
            @endforeach
        @elseif ($step === 2)
            <rect x="37" y="34" width="146" height="15" rx="7.5" fill="{{ $mist }}" />
            <text x="110" y="44" font-size="6.5" fill="{{ $ink }}" fill-opacity="0.6" text-anchor="middle">{{ $address }}</text>

            <rect x="37" y="56" width="146" height="84" rx="10" fill="url(#{{ $id }}-hero)" />
            <circle cx="160" cy="76" r="22" fill="#fff" fill-opacity="0.08" />
            <circle cx="56" cy="124" r="30" fill="#fff" fill-opacity="0.06" />
            <circle cx="58" cy="78" r="11" fill="#fff" />
            <text x="58" y="81" font-size="7.5" font-weight="700" fill="{{ $ink }}" text-anchor="middle">DB</text>
            <text x="48" y="110" font-size="13" font-weight="700" fill="#fff">Dan's Barbers</text>
            <text x="48" y="124" font-size="8" fill="#fde68a" letter-spacing="1">★★★★★</text>
            <text x="102" y="124" font-size="7" fill="#fff" fill-opacity="0.8">4.9 · Newry</text>

            <rect x="37" y="148" width="146" height="24" rx="12" fill="{{ $brand }}" />
            <text x="110" y="163.5" font-size="8.5" font-weight="700" fill="#fff" text-anchor="middle">Book now</text>

            <text x="39" y="190" font-size="8.5" font-weight="700" fill="{{ $ink }}">Services</text>
            @foreach (array_slice($menu, 0, 3) as $i => [$name, $length, $price])
                @php $y = 197 + $i * 22; @endphp
                <line x1="39" y1="{{ $y }}" x2="181" y2="{{ $y }}" stroke="{{ $ink }}" stroke-opacity="0.08" />
                <text x="39" y="{{ $y + 14 }}" font-size="7.5" font-weight="600" fill="{{ $ink }}">{{ $name }}</text>
                <text x="181" y="{{ $y + 14 }}" font-size="7.5" font-weight="700" fill="{{ $ink }}" text-anchor="end">{{ $price }}</text>
            @endforeach
        @else
            <circle cx="60" cy="60" r="19" fill="url(#{{ $id }}-hero)" />
            <circle cx="60" cy="60" r="21.5" fill="none" stroke="{{ $brand }}" stroke-width="1.5" />
            <text x="60" y="63.5" font-size="10" font-weight="700" fill="#fff" text-anchor="middle">DB</text>
            @foreach ([['128', 'posts'], ['2.4k', 'followers'], ['310', 'following']] as $i => [$n, $label])
                @php $x = 108 + $i * 30; @endphp
                <text x="{{ $x }}" y="58" font-size="9" font-weight="700" fill="{{ $ink }}" text-anchor="middle">{{ $n }}</text>
                <text x="{{ $x }}" y="68" font-size="5.5" fill="{{ $ink }}" fill-opacity="0.55" text-anchor="middle">{{ $label }}</text>
            @endforeach

            <text x="39" y="96" font-size="8.5" font-weight="700" fill="{{ $ink }}">Dan's Barbers</text>
            <text x="39" y="108" font-size="7" fill="{{ $ink }}" fill-opacity="0.7">Skin fades · beard trims · Newry</text>
            <path d="M40 116.5l2.5-2.5a2.2 2.2 0 013 3l-1 1m-2.5-.5l-2.5 2.5a2.2 2.2 0 01-3-3l1-1" fill="none" stroke="{{ $brand }}" stroke-width="1" stroke-linecap="round" transform="translate(1 1)" />
            <text x="49" y="121" font-size="7" font-weight="600" fill="{{ $brand }}">{{ $address }}</text>

            <rect x="39" y="130" width="142" height="20" rx="6" fill="{{ $ink }}" />
            <text x="110" y="143" font-size="8" font-weight="700" fill="#fff" text-anchor="middle">Book now</text>

            @foreach (range(0, 5) as $i)
                @php
                    $x = 39 + ($i % 3) * 48;
                    $y = 160 + intdiv($i, 3) * 48;
                    $tints = ['#e9ddef', '#d9c4e3', '#f1e9f4', '#cbb2d7', '#efe5f3', '#ddcbe6'];
                @endphp
                <rect x="{{ $x }}" y="{{ $y }}" width="46" height="46" rx="4" fill="{{ $tints[$i] }}" />
            @endforeach
        @endif
    </g>

    {{-- Something beside the phone for steps 2 and 3 --}}
    @if ($step === 2)
        {{-- Picking the website's colours --}}
        <g transform="translate(150 70) rotate(3)" filter="url(#{{ $id }}-shadow)">
            <rect width="66" height="62" rx="10" fill="#fff" />
            <text x="10" y="17" font-size="7.5" font-weight="700" fill="{{ $ink }}">Design</text>
            @foreach ([$brand, '#0f9f8f', '#d97706', $ink] as $i => $colour)
                @php $cx = 15 + ($i % 2) * 22; $cy = 31 + intdiv($i, 2) * 19; @endphp
                @if ($i === 0)<circle cx="{{ $cx }}" cy="{{ $cy }}" r="8.5" fill="none" stroke="{{ $ink }}" stroke-width="1.5" />@endif
                <circle cx="{{ $cx }}" cy="{{ $cy }}" r="6" fill="{{ $colour }}" />
            @endforeach
        </g>
    @elseif ($step === 3)
        {{-- The link sent in a chat --}}
        <g transform="translate(118 168) rotate(-2)" filter="url(#{{ $id }}-shadow)">
            <rect width="100" height="44" rx="12" fill="#dcf8c6" />
            <text x="10" y="17" font-size="7.5" font-weight="600" fill="{{ $ink }}">Book in here 👇</text>
            <text x="10" y="31" font-size="6.5" fill="#0f766e" text-decoration="underline">{{ \Illuminate\Support\Str::limit($address, 24) }}</text>
            <text x="90" y="40" font-size="5.5" fill="{{ $ink }}" fill-opacity="0.45" text-anchor="end">10:42 ✓✓</text>
        </g>
    @endif
</svg>
