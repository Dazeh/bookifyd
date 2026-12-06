<?php

/*
|--------------------------------------------------------------------------
| Who runs the platform, for the privacy policy and terms (/privacy, /terms)
|--------------------------------------------------------------------------
|
| Set these in .env: the legal name (your own name if you're a sole trader, or
| the company's registered name), a postal address, and an email that's read.
|
*/

return [
    'name' => env('LEGAL_NAME', env('APP_NAME', 'Bookifyd')),
    'address' => env('LEGAL_ADDRESS'),
    'email' => env('LEGAL_EMAIL', env('MAIL_FROM_ADDRESS')),

    // Shown at the top of both documents. Change it whenever either is updated.
    'updated' => '5 December 2026',
];
