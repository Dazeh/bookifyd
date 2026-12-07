<?php

/*
|--------------------------------------------------------------------------
| Shop subscriptions (what the platform charges businesses)
|--------------------------------------------------------------------------
|
| A monthly plan that includes some barbers, plus a per-barber price for each
| extra active, bookable team member. Both are Stripe Price IDs; create or
| change them with:  php artisan billing:prices --base=29 --extra=10
|
| Billing is off (everything free) until both prices are set.
*/

return [
    'base_price' => env('STRIPE_PRICE_BASE'),
    'extra_barber_price' => env('STRIPE_PRICE_EXTRA_BARBER'),

    // Barbers covered by the base price; each one beyond this is charged the extra price.
    'included_barbers' => (int) env('BILLING_INCLUDED_BARBERS', 1),

    // Card taken at sign-up, first charge when the trial ends. Only a shop's first subscription gets one.
    'trial_days' => (int) env('BILLING_TRIAL_DAYS', 14),

    // After a payment fails, days before the shop's website is paused (Stripe keeps retrying meanwhile).
    'grace_days' => (int) env('BILLING_GRACE_DAYS', 14),

    // Invite links: a business that signs up through another's link gets this many extra trial days,
    // and the one who invited them gets a month's subscription off once the new business starts paying.
    // 0 switches invite links off.
    'referral_bonus_days' => (int) env('BILLING_REFERRAL_BONUS_DAYS', 30),
];
