<?php

return [
    // Platform commission taken on deposits paid to connected shop accounts (percent).
    'platform_fee_percent' => (float) env('BOOKING_PLATFORM_FEE_PERCENT', 0),

    // Minimum online charge in minor units; smaller deposits are skipped.
    'minimum_charge' => 50,

    // Minutes a slot is held while the customer pays their deposit (Stripe requires >= 30).
    'payment_hold_minutes' => 30,

    /*
    | Each shop's mini site lives at {slug}.{shop_domain}, e.g. sharp-fade.example.com.
    | Leave SHOP_DOMAIN empty to serve shops at /book/{slug} on the main site instead.
    | When set, SESSION_DOMAIN must be ".{shop_domain}" so logins carry across subdomains.
    */
    'shop_domain' => env('SHOP_DOMAIN') ?: null,

    // News (shops' blog posts) is hidden for now: no menu item, pages, website section or sitemap
    // entries. Posts already written are kept and come back when this is turned on.
    'news_enabled' => (bool) env('NEWS_ENABLED', false),

    /*
    | Shops can also use their own domain (www.jossbarbers.co.uk). They point it, with a CNAME
    | record, at this hostname, which must reach this app (in Cloudflare: the fallback origin
    | for Cloudflare for SaaS, which issues each domain's certificate). Empty: the option is hidden.
    */
    'custom_domain_target' => env('CUSTOM_DOMAIN_TARGET') ?: null,

    // Slugs shops can't use: app paths, plus subdomains kept for the platform itself.
    'reserved_slugs' => [
        'admin', 'api', 'dashboard', 'login', 'logout', 'register', 'settings', 'explore', 'my-bookings',
        'stripe', 'shop', 'shops', 'booking', 'bookings', 'book', 'password', 'verify-email',
        'www', 'app', 'mail', 'email', 'smtp', 'imap', 'pop', 'ftp', 'ns1', 'ns2', 'mx', 'webmail',
        'help', 'support', 'status', 'blog', 'docs', 'static', 'assets', 'cdn', 'media', 'img', 'files',
        'dev', 'staging', 'test', 'demo', 'beta', 'm', 'mobile', 'auth', 'account', 'billing', 'pay', 'payments',
        'domains', 'customers', 'origin',
    ],
];
