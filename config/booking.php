<?php

return [
    // Platform commission taken on deposits paid to connected shop accounts (percent).
    'platform_fee_percent' => (float) env('BOOKING_PLATFORM_FEE_PERCENT', 0),

    // Minimum online charge in minor units; smaller deposits are skipped.
    'minimum_charge' => 50,

    // Minutes a slot is held while the customer pays their deposit (Stripe requires >= 30).
    'payment_hold_minutes' => 30,

    'reserved_slugs' => [
        'admin', 'api', 'dashboard', 'login', 'logout', 'register', 'settings', 'explore', 'my-bookings',
        'stripe', 'shop', 'shops', 'booking', 'bookings', 'book', 'password', 'verify-email',
    ],
];
