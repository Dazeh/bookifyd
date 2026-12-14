@props(['at' => null, 'short' => false])
{{-- Green "Online" while someone has the app open, otherwise when they were last around (App\Support\Presence). --}}
@php($online = \App\Support\Presence::isOnline($at))
<span {{ $attributes->class(['inline-flex items-center gap-1.5 text-xs', 'text-green-700 dark:text-green-400' => $online, 'text-zinc-500' => ! $online]) }}
    title="{{ $at ? 'Last seen '.$at->format('j M Y, H:i') : 'Not seen yet' }}">
    <span @class(['size-2 shrink-0 rounded-full', 'bg-green-500' => $online, 'bg-zinc-300 dark:bg-zinc-600' => ! $online])></span>
    @unless ($short && ! $online)
        {{ $online ? 'Online' : ($at ? 'Seen '.$at->diffForHumans(short: true) : 'Not seen yet') }}
    @endunless
</span>
