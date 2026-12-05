{{-- Simple Instagram / TikTok / Facebook marks in currentColor. Usage: <x-social-icon name="Instagram" class="size-5" /> --}}
@props(['name'])

<svg {{ $attributes->merge(['class' => 'size-5']) }} viewBox="0 0 24 24" aria-hidden="true" focusable="false">
    @switch(strtolower($name))
        @case('instagram')
            <rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="2" />
            <circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="2" />
            <circle cx="17.3" cy="6.7" r="1.3" fill="currentColor" />
            @break
        @case('tiktok')
            <path fill="currentColor" d="M16.2 2.5c.4 2.4 1.9 3.9 4.3 4.1v3.2c-1.6 0-3-.5-4.3-1.3v6.6a6.1 6.1 0 1 1-6.1-6.1h.5v3.3a2.9 2.9 0 1 0 2.4 2.8V2.5h3.2z" />
            @break
        @case('facebook')
            <path fill="currentColor" d="M13.5 21.5v-7.8h2.6l.4-3.1h-3V8.7c0-.9.3-1.5 1.5-1.5h1.6V4.4c-.3 0-1.2-.1-2.3-.1-2.3 0-3.9 1.4-3.9 4v2.3H7.8v3.1h2.6v7.8h3.1z" />
            @break
    @endswitch
</svg>
