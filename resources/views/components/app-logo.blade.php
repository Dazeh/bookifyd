@props(['mono' => false])
<x-brand-logo :mono="$mono" {{ $attributes->merge(['class' => 'h-7 text-zinc-900 dark:text-white']) }} />
