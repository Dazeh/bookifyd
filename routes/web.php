<?php

use App\Http\Controllers\BillingController;
use App\Http\Controllers\BookingPaymentController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\InstagramController;
use App\Http\Controllers\StripeConnectController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\SwitchShopController;
use App\Models\Booking;
use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

/*
|--------------------------------------------------------------------------
| Shop mini sites: {slug}.{shop_domain}
|--------------------------------------------------------------------------
|
| Registered first: routes without a domain match every host, so this group
| must be checked before the main site's "/" route. Any other path on a shop
| subdomain (login, livewire/update, ...) falls through to the main routes.
*/

if ($shopDomain = config('booking.shop_domain')) {
    Route::domain('{shop}.'.$shopDomain)->group(function () {
        Volt::route('/', 'public.shop')->name('shop.site');
        Route::get('llms.txt', [\App\Http\Controllers\LlmsController::class, 'shop'])->name('shop.llms');
        Route::get('manifest.webmanifest', [\App\Http\Controllers\ShopAppController::class, 'manifest'])->name('shop.manifest');
        Route::get('app-icon-{size}.png', [\App\Http\Controllers\ShopAppController::class, 'icon'])->whereNumber('size')->name('shop.app-icon');
        Volt::route('book/{serviceSlug}', 'public.shop')->name('shop.service');
        Volt::route('services/{serviceSlug}', 'public.service')->name('shop.service-page');
        Volt::route('news', 'public.news')->name('shop.news')->middleware(\App\Http\Middleware\EnsureNewsEnabled::class);
        Volt::route('news/{postSlug}', 'public.post')->name('shop.post')->middleware(\App\Http\Middleware\EnsureNewsEnabled::class);
        Route::get('sitemap.xml', [\App\Http\Controllers\SitemapController::class, 'shop'])->name('shop.sitemap');
        Volt::route('booking/{booking}', 'public.booking')->name('shop.booking');
        Volt::route('booking/{booking}/review', 'public.review')->name('shop.review');
        Volt::route('login', 'public.shop-login')->name('shop.login');
        Volt::route('my-bookings', 'public.shop-bookings')->name('shop.my-bookings');
        Volt::route('gift-vouchers', 'public.gift-vouchers')->name('shop.vouchers');
        Volt::route('memberships', 'public.memberships')->name('shop.memberships');
    });
}

/*
|--------------------------------------------------------------------------
| Public: marketing site, marketplace, shop booking pages
|--------------------------------------------------------------------------
*/

Route::get('/', HomeController::class)->name('home');
Route::get('sitemap.xml', \App\Http\Controllers\SitemapController::class)->name('sitemap');
Route::get('llms.txt', [\App\Http\Controllers\LlmsController::class, 'platform'])->name('llms');

// The dashboard as an installable app (Add to Home Screen).
Route::get('manifest.webmanifest', fn () => response()->json([
    'name' => config('app.name'),
    'short_name' => config('app.name'),
    'description' => 'Your diary, clients and bookings.',
    'id' => '/dashboard',
    'start_url' => '/dashboard?source=app',
    'scope' => '/',
    'display' => 'standalone',
    'orientation' => 'portrait',
    'background_color' => '#201521',   // the splash screen Android shows while the app opens
    'theme_color' => '#201521',
    'icons' => [
        ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        // Full-bleed background with the mark inside the safe zone, so Android can mask it to any shape.
        ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
    'shortcuts' => [
        ['name' => 'Today', 'url' => '/dashboard'],
        ['name' => 'Calendar', 'url' => '/dashboard/calendar'],
        ['name' => 'Clients', 'url' => '/dashboard/customers'],
    ],
], 200, ['Content-Type' => 'application/manifest+json']))->name('manifest');

// A shop's invite link for other businesses: remember who sent them, then on to signing up.
Route::get('join/{code}', function (Request $request, string $code) {
    $shop = Shop::where('referral_code', strtolower($code))->first();
    $next = $request->user() ? redirect()->route('shop.create') : redirect()->route('register', ['type' => 'business']);

    if (! $shop || ! app(\App\Services\BillingService::class)->referralsEnabled()) {
        return $next;
    }

    return $next->withCookie(cookie(\App\Models\Referral::COOKIE, $shop->referral_code, \App\Models\Referral::COOKIE_DAYS * 24 * 60));
})->where('code', '[A-Za-z0-9]{4,16}')->middleware('throttle:30,1')->name('referral');

// A new team member's emailed invite: set up a login (or sign in) and land in the shop's diary.
Volt::route('team/join/{staff}', 'team-join')->middleware(['signed:relative', 'throttle:30,1'])->name('team.join');

Volt::route('explore', 'public.explore')->name('explore');
// Campaign pages for businesses in a town or region (Admin → Campaign pages).
Route::get('in/{campaign:slug}', \App\Http\Controllers\CampaignController::class)->name('campaign');
Route::view('privacy', 'legal.privacy')->name('privacy');
Route::view('terms', 'legal.terms')->name('terms');
Volt::route('contact', 'public.contact')->name('contact');
Route::get('pricing', \App\Http\Controllers\PricingController::class)->name('pricing');
Route::get('compare/setmore', [\App\Http\Controllers\PricingController::class, 'setmore'])->name('compare.setmore');
Volt::route('report/{shop}', 'public.report-shop')->name('shop.report');
if ($shopDomain) {
    // Old /book/{slug} links keep working by forwarding to the shop's subdomain.
    Route::get('book/{shop}', fn (Request $request, Shop $shop) => redirect()->away($shop->bookingUrl($request->query()), 301))
        ->name('shop.show');
    Route::get('book/{shop}/{serviceSlug}', fn (Shop $shop, string $serviceSlug) => redirect()->away(Shop::urlForSlug($shop->slug).'/book/'.$serviceSlug, 301));
} else {
    Volt::route('book/{shop}', 'public.shop')->name('shop.show');
    // Before book/{shop}/{serviceSlug}, which would take "news" for a service.
    Volt::route('book/{shop}/news', 'public.news')->name('shop.news.main')->middleware(\App\Http\Middleware\EnsureNewsEnabled::class);
    Volt::route('book/{shop}/{serviceSlug}', 'public.shop')->name('shop.show.service');
    Volt::route('book/{shop}/services/{serviceSlug}', 'public.service')->name('shop.service-page.main');
    Volt::route('book/{shop}/news/{postSlug}', 'public.post')->name('shop.post.main')->middleware(\App\Http\Middleware\EnsureNewsEnabled::class);
}

// Guests manage their booking via the unguessable UUID link emailed to them. It lives on the
// shop's own website; this main-site address forwards there (older emails link to it).
if ($shopDomain) {
    Route::get('booking/{booking}', fn (Booking $booking) => redirect()->away($booking->manageUrl(), 301))->name('booking.show');
    Route::get('booking/{booking}/review', fn (Request $request, Booking $booking) => redirect()->away($booking->reviewUrl((int) $request->query('rating') ?: null), 301))->name('booking.review');
} else {
    Volt::route('booking/{booking}', 'public.booking')->name('booking.show');
    Volt::route('booking/{booking}/review', 'public.review')->name('booking.review');
}
Route::get('booking/{booking}/calendar.ics', [CalendarController::class, 'booking'])->name('booking.calendar');

// A team member's bookings, for their own calendar app to subscribe to (the token is the key).
Route::get('calendar/{token}.ics', [CalendarController::class, 'staff'])->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:60,1')->name('calendar.feed');

// Clients stopping a shop's follow-up emails (review requests, "time to book again").
Route::get('clients/{customer}/emails', fn (\App\Models\Customer $customer) => view('client-unsubscribe', ['customer' => $customer, 'subscribed' => ! $customer->emails_opt_out_at]))
    ->middleware('signed')->name('client.unsubscribe');
Route::post('clients/{customer}/emails', function (Request $request, \App\Models\Customer $customer) {
    $customer->forceFill(['emails_opt_out_at' => $request->boolean('resubscribe') ? null : now()])->save();

    return view('client-unsubscribe', ['customer' => $customer, 'subscribed' => ! $customer->emails_opt_out_at]);
})->middleware('signed')->name('client.unsubscribe.update');
Route::get('booking/{booking}/pay', [BookingPaymentController::class, 'pay'])->name('booking.pay');
Route::get('booking/{booking}/paid', [BookingPaymentController::class, 'paid'])->name('booking.paid');
Route::get('membership/{membership}/joined', [\App\Http\Controllers\MembershipController::class, 'joined'])->name('membership.joined');
Route::get('booking/{booking}/tipped', [BookingPaymentController::class, 'tipped'])->name('booking.tipped');

Route::post('stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

// Gift vouchers: buying one on a shop's site without subdomains, Stripe's return page, and the voucher itself.
if (! $shopDomain) {
    Volt::route('gift-vouchers/{shop}', 'public.gift-vouchers')->name('shop.vouchers.main');
    Volt::route('memberships/{shop}', 'public.memberships')->name('shop.memberships.main');
}
Route::get('gift-voucher/{voucher}/paid', [\App\Http\Controllers\GiftVoucherController::class, 'paid'])->name('voucher.paid');
Route::get('gift-voucher/{voucher}', [\App\Http\Controllers\GiftVoucherController::class, 'show'])->name('voucher.show');

// Callbacks Meta requires of the Instagram app (signed with the app secret; no CSRF token).
Route::post('instagram/deauthorize', [InstagramController::class, 'deauthorize'])->name('instagram.deauthorize');
Route::post('instagram/deletion', [InstagramController::class, 'deletion'])->name('instagram.deletion');
Route::get('instagram/deletion/{code}', [InstagramController::class, 'deletionStatus'])->name('instagram.deletion.status');
Route::post('twilio/status', \App\Http\Controllers\TwilioStatusController::class)->name('twilio.status');

/*
|--------------------------------------------------------------------------
| Signed-in users
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->group(function () {
    Route::view('get-started', 'get-started')->name('get-started');
    Volt::route('my-bookings', 'account.bookings')->name('my-bookings');
    Volt::route('shop/create', 'onboarding.create-shop')->name('shop.create');
    Route::post('shop/switch/{shop:id}', SwitchShopController::class)->name('shop.switch');

    Route::redirect('settings', 'settings/profile');
    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->middleware('not-impersonating')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
    Volt::route('settings/two-factor', 'settings.two-factor')->middleware('not-impersonating')->name('settings.two-factor');
    Route::get('settings/export', \App\Http\Controllers\DataExportController::class)->middleware(['not-impersonating', 'throttle:5,1'])->name('settings.export');
});

/*
|--------------------------------------------------------------------------
| Shop dashboard (owners, managers and staff)
|--------------------------------------------------------------------------
*/

// Billing stays reachable without a subscription: it's where they start or restore one.
Route::middleware(['auth', 'shop'])->prefix('dashboard/billing')->group(function () {
    Volt::route('/', 'dashboard.billing')->name('dashboard.billing');
    // The last step of setting up a new business: start the free trial (no sidebar, like the steps before it).
    Volt::route('start', 'onboarding.start-trial')->name('onboarding.trial');
    Route::middleware('not-impersonating')->group(function () {
    Route::get('checkout', [BillingController::class, 'checkout'])->name('dashboard.billing.checkout');
    Route::get('return', [BillingController::class, 'return'])->name('dashboard.billing.return');
    Route::get('portal', [BillingController::class, 'portal'])->name('dashboard.billing.portal');
    });
});

// Help and notifications work even when billing has lapsed: that's often when people need help.
Route::middleware(['auth', 'shop'])->prefix('dashboard')->group(function () {
    Volt::route('notifications', 'dashboard.notifications')->name('dashboard.notifications');
    Volt::route('support', 'dashboard.support')->name('dashboard.support');
    Volt::route('support/{ticket}', 'dashboard.support-ticket')->name('dashboard.support.show');
});

Route::middleware(['auth', 'shop', 'subscribed'])->prefix('dashboard')->group(function () {
    Volt::route('/', 'dashboard.overview')->name('dashboard');
    Volt::route('calendar', 'dashboard.calendar')->name('dashboard.calendar');
    Volt::route('bookings', 'dashboard.bookings')->name('dashboard.bookings');
    Volt::route('customers', 'dashboard.customers')->name('dashboard.customers');
    Volt::route('customers/{customer}', 'dashboard.customer')->name('dashboard.customers.show');
    Route::get('bookings/{booking}/photos/{index}', \App\Http\Controllers\BookingPhotoController::class)->whereNumber('index')->name('dashboard.booking-photo');
    Route::get('customers/{customer}/photos/{index}', [\App\Http\Controllers\BookingPhotoController::class, 'customer'])->whereNumber('index')->name('dashboard.customer-photo');

    Route::middleware('shop.manager')->group(function () {
        Volt::route('insights', 'dashboard.insights')->name('dashboard.insights');
        Volt::route('reviews', 'dashboard.reviews')->name('dashboard.reviews');
        Volt::route('invite', 'dashboard.referrals')->name('dashboard.referrals');
        Volt::route('services', 'dashboard.services')->name('dashboard.services');
        Volt::route('import', 'dashboard.import')->name('dashboard.import');
        Volt::route('team', 'dashboard.staff')->name('dashboard.staff');
        Volt::route('team/{staff}', 'dashboard.staff-edit')->name('dashboard.staff.edit');
        Volt::route('hours', 'dashboard.hours')->name('dashboard.hours');
        Volt::route('settings', 'dashboard.settings')->name('dashboard.settings');
        Volt::route('website', 'dashboard.website')->name('dashboard.website');
        Volt::route('news', 'dashboard.posts')->name('dashboard.posts')->middleware(\App\Http\Middleware\EnsureNewsEnabled::class);
        Volt::route('vouchers', 'dashboard.vouchers')->name('dashboard.vouchers');

        Route::middleware('not-impersonating')->group(function () {
            Route::get('stripe/connect', [StripeConnectController::class, 'connect'])->name('dashboard.stripe.connect');
            Route::get('stripe/return', [StripeConnectController::class, 'return'])->name('dashboard.stripe.return');
            Route::get('stripe/dashboard', [StripeConnectController::class, 'dashboard'])->name('dashboard.stripe.dashboard');
            Route::get('instagram/connect', [InstagramController::class, 'connect'])->name('dashboard.instagram.connect');
            Route::get('instagram/callback', [InstagramController::class, 'callback'])->name('dashboard.instagram.callback');
        });
    });
});

/*
|--------------------------------------------------------------------------
| Platform admin (users with is_admin; grant with `php artisan admin:grant`)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'admin'])->prefix('admin')->group(function () {
    Volt::route('/', 'admin.overview')->name('admin.overview');
    Volt::route('insights', 'admin.insights')->name('admin.insights');
    Volt::route('growth', 'admin.growth')->name('admin.growth');
    Volt::route('shops', 'admin.shops')->name('admin.shops');
    Volt::route('shops/{shop:id}', 'admin.shop')->name('admin.shops.show');
    Volt::route('shop-health', 'admin.shop-health')->name('admin.shop-health');
    Volt::route('review', 'admin.review')->name('admin.review');
    Volt::route('users', 'admin.users')->name('admin.users');
    Volt::route('users/{user}', 'admin.user')->name('admin.users.show');
    Volt::route('bookings', 'admin.bookings')->name('admin.bookings');
    Volt::route('emails', 'admin.emails')->name('admin.emails');
    Volt::route('texts', 'admin.texts')->name('admin.texts');
    Volt::route('activity', 'admin.activity')->name('admin.activity');
    Volt::route('tickets', 'admin.tickets')->name('admin.tickets');
    Volt::route('tickets/{ticket}', 'admin.ticket')->name('admin.tickets.show');
    Volt::route('system', 'admin.system')->name('admin.system');
    Route::post('users/{user}/impersonate', [ImpersonationController::class, 'start'])->name('admin.impersonate');

    // Owner admins only.
    Route::middleware('admin:owner')->group(function () {
        Volt::route('pricing', 'admin.pricing')->name('admin.pricing');
        Volt::route('settings', 'admin.settings')->name('admin.settings');
        Volt::route('campaigns', 'admin.campaigns')->name('admin.campaigns');
        Volt::route('business-types', 'admin.business-types')->name('admin.business-types');
        Volt::route('announcements', 'admin.announcements')->name('admin.announcements');
        Volt::route('broadcasts', 'admin.broadcasts')->name('admin.broadcasts');
    });
});

Route::post('impersonate/stop', [ImpersonationController::class, 'stop'])->middleware('auth')->name('impersonate.stop');

// Shop owners unsubscribing from platform updates (the link in those emails).
Route::get('email/unsubscribe/{user}', fn (\App\Models\User $user) => view('email-unsubscribe', ['user' => $user, 'subscribed' => ! $user->email_opt_out_at]))
    ->middleware('signed')->name('email.unsubscribe');
Route::post('email/unsubscribe/{user}', function (Request $request, \App\Models\User $user) {
    $user->forceFill(['email_opt_out_at' => $request->boolean('resubscribe') ? null : now()])->save();

    return view('email-unsubscribe', ['user' => $user, 'subscribed' => ! $user->email_opt_out_at, 'changed' => true]);
})->middleware('signed')->name('email.unsubscribe.update');

require __DIR__.'/auth.php';
