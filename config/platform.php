<?php

/*
| Platform-wide switches. Owner admins change these in admin → Settings (App\Support\PlatformSettings);
| the values here are the defaults until they do.
*/

return [
    // New businesses can create a shop. Off: people can still sign up and book, but not list a business.
    'signups_open' => (bool) env('PLATFORM_SIGNUPS_OPEN', true),

    // Email owners of unpublished shops a reminder to finish setting up (once, a few days after signing up).
    'nudges' => (bool) env('PLATFORM_SETUP_NUDGES', false),

    // Shown in emails and to suspended shops as the way to get help.
    'support_email' => env('PLATFORM_SUPPORT_EMAIL', env('LEGAL_EMAIL')),
];
