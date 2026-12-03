{{-- Shown to visitors while a shop's subscription is lapsed. Says nothing about billing. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['fullTitle' => $shop->name, 'appearance' => false])
        <meta name="robots" content="noindex" />
    </head>
    <body class="flex min-h-screen items-center justify-center bg-zinc-50 px-4 text-zinc-900 antialiased">
        <div class="max-w-md text-center">
            <h1 class="text-2xl font-semibold">{{ $shop->name }}</h1>
            <p class="mt-3 text-zinc-600">Online booking is temporarily unavailable. Please get in touch with us directly.</p>
            @if ($shop->phone)
                <a href="tel:{{ $shop->phone }}" class="mt-6 inline-block rounded-lg bg-zinc-900 px-5 py-3 text-sm font-semibold text-white">Call {{ $shop->phone }}</a>
            @endif
            @if ($shop->fullAddress())
                <p class="mt-4 text-sm text-zinc-500">{{ $shop->fullAddress() }}</p>
            @endif
        </div>
    </body>
</html>
