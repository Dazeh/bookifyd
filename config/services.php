<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Text message reminders. FROM is the fallback sender: a Twilio number (+44...) or a name of up to 11 letters.
    'twilio' => [
        'sid' => env('TWILIO_SID'),
        'token' => env('TWILIO_TOKEN'),
        'from' => env('TWILIO_FROM'),
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),                  // "Your account" endpoint
        'connect_webhook_secret' => env('STRIPE_CONNECT_WEBHOOK_SECRET'),  // "Connected accounts" endpoint (deposits)
    ],

    // Google Tag Manager (GA4) on Bookifyd's own pages only, after cookie consent. See partials/cookie-consent.
    'gtm' => [
        'id' => env('GTM_ID'),
        // Advertising tags in the container (the Meta Pixel): the banner and privacy policy then ask about,
        // and describe, advertising cookies too, and accepting allows them (Consent Mode's ad_storage).
        'advertising' => (bool) env('GTM_ADVERTISING', false),
    ],

    // Instagram API with Unified Login: shops connect their Business or Creator account so their
    // reels play on their website in our own player. The Meta app's App ID and App secret (App settings →
    // Basic) and the configuration ID from Instagram → API setup with Unified login. See App\Services\Instagram.
    // Cloudflare for SaaS: adds each shop's own domain as a custom hostname, so it gets a certificate.
    // The token needs Zone → SSL and Certificates → Edit on the zone. Without them, domains are checked by DNS only.
    'cloudflare' => [
        'zone_id' => env('CLOUDFLARE_ZONE_ID'),
        'token' => env('CLOUDFLARE_API_TOKEN'),
    ],

    'instagram' => [
        'client_id' => env('INSTAGRAM_CLIENT_ID'),
        'client_secret' => env('INSTAGRAM_CLIENT_SECRET'),
        'config_id' => env('INSTAGRAM_CONFIG_ID'),
    ],

];
