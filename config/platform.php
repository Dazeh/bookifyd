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

    // Email owner admins when someone signs up: 'all', 'business' (only people signing up to run a business) or 'off'.
    'signup_alerts' => env('PLATFORM_SIGNUP_ALERTS', 'all'),

    // Text message reminders (Twilio): 'off', 'chosen' (only shops an admin allows) or 'all'.
    'sms' => env('PLATFORM_SMS', 'off'),

    // Texts each shop can send per calendar month, included in their plan. Reminders past it go by email only.
    'sms_allowance' => (int) env('PLATFORM_SMS_ALLOWANCE', 100),

    // Who texts appear to come from: 'shop' (each shop's name) or 'platform' (TWILIO_FROM).
    'sms_sender' => env('PLATFORM_SMS_SENDER', 'shop'),

    // Rough cost of one text part, in pence, for the admin's cost estimates.
    'sms_part_cost' => env('PLATFORM_SMS_PART_COST', '4'),

    // Connecting Instagram for reels: 'chosen' (only shops an admin allows, e.g. until Meta's App Review is
    // approved, as nobody else can log in) or 'all'. Needs the INSTAGRAM_* settings in config/services.php.
    'instagram' => env('PLATFORM_INSTAGRAM', 'chosen'),

    // Gift vouchers: shops sell them on their websites through their own Stripe account, and clients use
    // them when booking. Off: nothing new is sold or used online (vouchers already sold can still be
    // marked off in the shop). See App\Services\GiftVouchers.
    'vouchers' => (bool) env('PLATFORM_VOUCHERS', false),

    // Shown in emails and to suspended shops as the way to get help.
    'support_email' => env('PLATFORM_SUPPORT_EMAIL', env('LEGAL_EMAIL')),

    // Social profiles linked from the main site's header. Blank hides the icon.
    'social' => [
        'facebook' => env('SOCIAL_FACEBOOK', 'https://www.facebook.com/people/Bookifyd/61597516791886/'),
        'instagram' => env('SOCIAL_INSTAGRAM', 'https://www.instagram.com/bookifyd/'),
    ],
];
