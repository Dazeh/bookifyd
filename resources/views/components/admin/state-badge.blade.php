@props(['shop'])
@php
    $state = $shop->billingState();
    [$label, $color] = \App\Models\Shop::BILLING_STATES[$state];
    if ($state === 'suspended' && $shop->suspended_at) {
        $label = 'Suspended by admin';
    }
@endphp
<flux:badge size="sm" :color="$color" {{ $attributes }}>{{ $label }}</flux:badge>
