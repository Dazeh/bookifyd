<?php

namespace App\Models;

use App\Enums\DepositType;
use App\Observers\ShopActivity;
use App\Services\BillingService;
use App\Support\Color;
use App\Support\Money;
use App\Support\ShopSite;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

#[ObservedBy(ShopActivity::class)]
class Shop extends Model
{
    use HasFactory;

    protected $guarded = [
        'id', 'owner_id', 'stripe_account_id', 'stripe_charges_enabled',
        // Billing is only ever written from Stripe's side (BillingService).
        'billing_customer_id', 'subscription_id', 'subscription_status', 'trial_ends_at',
        'subscription_renews_at', 'payment_failed_at', 'billed_extra_barbers',
        // Platform admin controls.
        'billing_exempt', 'suspended_at', 'suspension_reason', 'is_demo',
        // Set once, from the campaign page they signed up from.
        'campaign_page_id',
        'plan_base_amount', 'plan_extra_amount',
        // Set through App\Services\CustomDomains, which checks the domain first.
        'custom_domain', 'custom_domain_verified_at', 'custom_domain_cf_id', 'custom_domain_checked_at', 'custom_domain_error',
        // The sign-up offer they joined under (BillingService).
        'signup_code_id', 'signup_offer_percent', 'signup_offer_months', 'signup_offer_applied_at',
        'site_reviewed_at', 'canceled_at', 'cancel_reason', 'cancel_comment', 'nudged_at', 'sms_allowed', 'instagram_allowed', 'referral_code',
    ];

    // Mirror the column defaults so a freshly created shop has them before it is reloaded.
    protected $attributes = [
        'deposit_type' => 'none',
        'deposit_value' => 0,
        'sms_allowed' => false,
        'instagram_allowed' => false,
        'vouchers_enabled' => false,
        'voucher_months' => 12,
        'sms_reminders' => true,
        'review_requests' => true,
        'waitlist_enabled' => true,
        'staff_see_all_bookings' => false,
        'booking_photos' => false,
        'is_demo' => false,
        'rebook_reminder_weeks' => 0,
        'deposit_no_show_threshold' => 0,
    ];

    protected static function booted(): void
    {
        // Client photos are files, not rows: the database's cascade wouldn't remove them.
        static::deleting(fn (Shop $shop) => \App\Support\BookingPhotos::deleteForShop($shop));

        // Links to a shop on its own domain are found by its slug.
        static::saved(function (Shop $shop) {
            if ($shop->custom_domain && $shop->wasChanged('slug')) {
                \App\Services\CustomDomains::forget();
            }
        });
        static::deleted(fn (Shop $shop) => $shop->custom_domain && \App\Services\CustomDomains::forget());
    }

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'custom_domain_verified_at' => 'datetime',
            'custom_domain_checked_at' => 'datetime',
            'allow_staff_selection' => 'boolean',
            'require_login' => 'boolean',
            'sms_allowed' => 'boolean',
            'instagram_allowed' => 'boolean',
            'vouchers_enabled' => 'boolean',
            'voucher_amounts' => 'array',
            'voucher_months' => 'integer',
            'sms_reminders' => 'boolean',
            'review_requests' => 'boolean',
            'waitlist_enabled' => 'boolean',
            'staff_see_all_bookings' => 'boolean',
            'booking_photos' => 'boolean',
            'is_demo' => 'boolean',
            'rebook_reminder_weeks' => 'integer',
            'deposit_no_show_threshold' => 'integer',
            'stripe_charges_enabled' => 'boolean',
            'deposit_type' => DepositType::class,
            'site' => 'array',
            'site_draft' => 'array',
            'trial_ends_at' => 'datetime',
            'discount_ends_at' => 'datetime',
            'signup_offer_percent' => 'integer',
            'signup_offer_months' => 'integer',
            'signup_offer_applied_at' => 'datetime',
            'subscription_renews_at' => 'datetime',
            'payment_failed_at' => 'datetime',
            'billing_exempt' => 'boolean',
            'suspended_at' => 'datetime',
            'site_reviewed_at' => 'datetime',
            'canceled_at' => 'datetime',
            'nudged_at' => 'datetime',
            'booking_questions' => 'array',
            'tips_enabled' => 'boolean',
            'birthday_messages' => 'boolean',
        ];
    }

    /** Monthly plans the shop sells, like "Unlimited trims, £35 a month". */
    public function membershipPlans(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MembershipPlan::class);
    }

    /** Clients can join a membership online: a plan on sale, and the shop takes card payments. */
    public function sellsMemberships(): bool
    {
        return $this->canTakePayments() && $this->membershipPlans()->where('is_active', true)->exists();
    }

    /** The page listing the shop's memberships, on its own website. */
    public function membershipsUrl(): string
    {
        return config('booking.shop_domain')
            ? route('shop.memberships', ['shop' => $this->slug])
            : route('shop.memberships.main', ['shop' => $this->slug]);
    }

    /** What the shop sells over the counter, shown on its website. */
    public function products(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Product::class)->chaperone();
    }

    /** News posts on the shop's website. */
    public function posts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Post::class)->chaperone();
    }

    /** The shop's news page, listing its posts. */
    public function newsUrl(): string
    {
        return config('booking.shop_domain')
            ? route('shop.news', ['shop' => $this->slug])
            : route('shop.news.main', ['shop' => $this->slug]);
    }

    /** Prepaid bundles the shop sells, like "5 haircuts for £80". */
    public function packages(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Package::class);
    }

    /**
     * The questions clients answer when they book: [['question' => ..., 'required' => bool, 'new_only' => bool], ...].
     *
     * @return list<array{question: string, required: bool, new_only: bool}>
     */
    public function bookingQuestions(?Customer $customer = null): array
    {
        $isNew = ! $customer?->exists || ! $customer->bookings()->whereIn('status', ['confirmed', 'completed'])->exists();

        return collect($this->booking_questions ?? [])
            ->filter(fn ($q) => is_array($q) && filled($q['question'] ?? null))
            ->reject(fn ($q) => ! empty($q['new_only']) && ! $isNew)
            ->map(fn ($q) => ['question' => (string) $q['question'], 'required' => ! empty($q['required']), 'new_only' => ! empty($q['new_only'])])
            ->values()->all();
    }

    /** Tips can be paid online: switched on, and the shop takes card payments. */
    public function takesTips(): bool
    {
        return $this->tips_enabled && $this->canTakePayments();
    }

    /** Gift vouchers sold on the shop's website (see App\Services\GiftVouchers). */
    public function giftVouchers(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(GiftVoucher::class);
    }

    /** The shop's type of business (admins manage the list: admin → Business types). */
    public function businessType(): ?BusinessType
    {
        return BusinessType::forKey($this->business_type);
    }

    /** "Nail salon": the type's name, even if admins have since hidden it. */
    public function typeName(string $fallback = 'Business'): string
    {
        return $this->businessType()?->name ?? $fallback;
    }

    /** What a team member is called, by type of business (for job titles and booking wording). */
    public function staffNoun(): string
    {
        return $this->businessType()?->staff_noun ?: 'stylist';
    }

    /** Website design a new business starts with, before they pick one in the builder. */
    public function defaultTemplate(): string
    {
        return $this->business_type === 'nail_salon' ? 'blush' : \App\Support\ShopSite::DEFAULT_TEMPLATE;
    }

    /** Minutes between the start times clients can pick ("Show a start time every"). */
    public const SLOT_INTERVALS = [5, 10, 15, 20, 30, 45, 60];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = trim(Str::limit(Str::slug($name), 44, ''), '-') ?: 'shop';
        if (strlen($base) < 3) {
            $base .= '-shop';
        }
        $slug = $base;
        $i = 2;

        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()
            || in_array($slug, config('booking.reserved_slugs'), true)) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function staff(): HasMany
    {
        return $this->hasMany(Staff::class)->orderBy('sort_order')->orderBy('name');
    }

    /** The connected Instagram account whose reels play on the website, if any. */
    public function instagramAccount(): HasOne
    {
        return $this->hasOne(InstagramAccount::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class)->orderBy('sort_order')->orderBy('name');
    }

    public function serviceCategories(): HasMany
    {
        return $this->hasMany(ServiceCategory::class)->orderBy('sort_order')->orderBy('name');
    }

    /** Shop-level opening hours (rows with no staff member). */
    public function openingHours(): HasMany
    {
        return $this->hasMany(WorkingHour::class)->whereNull('staff_id')->orderBy('day_of_week')->orderBy('starts_at');
    }

    public function timeOff(): HasMany
    {
        return $this->hasMany(TimeOff::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function waitlist(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class);
    }

    /** Businesses this shop invited. */
    /** The campaign page they signed up from, if any. */
    public function campaignPage(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CampaignPage::class);
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_shop_id');
    }

    /** The sign-up code it subscribed with, if any. */
    public function signupCode(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(SignupCode::class);
    }

    /** How this shop found us, if another business invited it. */
    public function referredBy(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Referral::class, 'referred_shop_id');
    }

    /** The shop's invite link for other businesses (the code is made the first time it's asked for). */
    public function referralUrl(): string
    {
        if (! $this->referral_code) {
            do {
                $code = strtolower(Str::random(8));
            } while (static::where('referral_code', $code)->exists());

            $this->forceFill(['referral_code' => $code])->save();
        }

        return \App\Support\MainSite::route('referral', $this->referral_code);
    }

    /** ['average' => 4.8, 'count' => 12]: every review counts, including any the shop has hidden. */
    public function rating(): array
    {
        $row = $this->reviews()->toBase()->selectRaw('avg(rating) as average, count(*) as total')->first();

        return ['average' => $row->total ? round((float) $row->average, 1) : null, 'count' => (int) $row->total];
    }

    /**
     * Shops listed for the public to find (homepage, search, sitemap, llms.txt): published ones,
     * minus demos, which only people with the link see.
     */
    /** Leave out demo shops, so their made-up bookings and clients don't skew the admin's figures. */
    public function scopeReal($query): void
    {
        $query->where('shops.is_demo', false);
    }

    public function scopeListed($query)
    {
        $query->published()->where('is_demo', false);
    }

    /** Shops visitors can see: published, not suspended, and paid up (or in a trial / grace period) when billing is on. */
    public function scopePublished($query)
    {
        $query->where('is_published', true)->whereNull('suspended_at');

        if (app(BillingService::class)->enabled()) {
            $query->where(fn ($q) => $q
                ->where('billing_exempt', true)
                ->orWhereIn('subscription_status', ['trialing', 'active'])
                ->orWhere(fn ($q) => $q
                    ->whereIn('subscription_status', ['past_due', 'unpaid'])
                    ->where('payment_failed_at', '>', now()->subDays(config('billing.grace_days')))));
        }

        return $query;
    }

    /** Shops in a given billingState(), for the admin's filters. Mirrors billingState() in SQL. */
    public function scopeInBillingState($query, string $state)
    {
        $graceStart = now()->subDays(config('billing.grace_days'));
        $failing = ['past_due', 'unpaid'];
        $ended = ['canceled', 'paused', 'incomplete_expired'];

        // Billing off: everyone not suspended is free.
        if (! app(BillingService::class)->enabled()) {
            return match ($state) {
                'suspended' => $query->whereNotNull('suspended_at'),
                'free' => $query->whereNull('suspended_at'),
                default => $query->whereRaw('1 = 0'),
            };
        }

        if ($state === 'suspended') {
            return $query->where(fn ($q) => $q
                ->whereNotNull('suspended_at')
                ->orWhere(fn ($q) => $q
                    ->where('billing_exempt', false)
                    ->where(fn ($q) => $q
                        ->whereIn('subscription_status', $ended)
                        ->orWhere(fn ($q) => $q
                            ->whereIn('subscription_status', $failing)
                            ->where(fn ($q) => $q->whereNull('payment_failed_at')->orWhere('payment_failed_at', '<=', $graceStart))))));
        }

        if ($state === 'free') {
            return $query->whereNull('suspended_at')->where('billing_exempt', true);
        }

        // The rest are paying shops: not suspended, not free.
        $query->whereNull('suspended_at')->where('billing_exempt', false);

        return match ($state) {
            'trialing', 'active' => $query->where('subscription_status', $state),
            'grace' => $query->whereIn('subscription_status', $failing)->where('payment_failed_at', '>', $graceStart),
            'none' => $query->where(fn ($q) => $q
                ->whereNull('subscription_status')
                ->orWhereNotIn('subscription_status', ['trialing', 'active', ...$failing, ...$ended])),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** Labels and badge colours for billingState(), as the platform admin sees them. */
    public const BILLING_STATES = [
        'trialing' => ['Trial', 'sky'],
        'active' => ['Active', 'green'],
        'grace' => ['Payment failed', 'amber'],
        'suspended' => ['Suspended', 'red'],
        'none' => ['No subscription', 'zinc'],
        'free' => ['Free', 'violet'],
    ];

    public function billingState(): string
    {
        // A platform admin's suspension overrides everything, billing on or off.
        if ($this->suspended_at) {
            return 'suspended';
        }

        if ($this->billing_exempt || ! app(BillingService::class)->enabled()) {
            return 'free';
        }

        return match ($this->subscription_status) {
            'trialing' => 'trialing',
            'active' => 'active',
            'past_due', 'unpaid' => $this->graceEndsAt()?->isFuture() ? 'grace' : 'suspended',
            'canceled', 'paused', 'incomplete_expired' => 'suspended',
            default => 'none',   // null or 'incomplete'
        };
    }

    /** A new business that has never subscribed: it still has setup's last step, starting the trial, to do. */
    public function needsFirstSubscription(): bool
    {
        return $this->billingState() === 'none' && ! $this->subscription_id;
    }

    /** Whether the website is up and the dashboard usable. */
    public function isSubscribed(): bool
    {
        return in_array($this->billingState(), ['free', 'trialing', 'active', 'grace'], true);
    }

    public function graceEndsAt(): ?Carbon
    {
        return $this->payment_failed_at?->copy()->addDays(config('billing.grace_days'));
    }

    /** What's stopping this shop taking bookings, in words for the owner (empty when it's all done). */
    public function setupGaps(): array
    {
        return array_values(array_filter([
            $this->services()->active()->exists() ? null : 'Add the services you offer, with prices',
            $this->staff()->bookable()->exists() ? null : 'Add at least one team member clients can book',
            $this->openingHours()->exists() ? null : 'Set your opening hours',
            $this->is_published ? null : 'Publish your website so clients can find you and book',
        ]));
    }

    /** Things a good booking website usually has that this one is missing, for admin → Shop health. */
    public function qualityFlags(): array
    {
        $sections = collect($this->site()->visibleSections());
        $visit = $sections->firstWhere('type', 'visit');

        return array_values(array_filter([
            $this->logo_path ? null : 'No logo',
            $sections->contains(fn ($s) => $s['type'] === 'gallery' && ! empty($s['settings']['images'])) || $this->cover_path ? null : 'No photos',
            filled($this->description) || $sections->contains(fn ($s) => $s['type'] === 'about' && filled($s['settings']['body'] ?? null)) ? null : 'No description',
            $this->fullAddress() ? null : 'No address',
            $visit && ShopSite::pin($visit) ? null : 'No map pin',
            $this->phone || $this->email ? null : 'No phone or email',
        ]));
    }

    /** Visitors can see the site: published and subscribed. */
    public function isLive(): bool
    {
        return $this->is_published && $this->isSubscribed();
    }

    /** Deposit (minor units) a customer must pay online for the given service. */
    public function depositFor(Service $service): int
    {
        return $this->depositForPrice($service->price);
    }

    /**
     * Whether this client is asked for the deposit. Shops can ask only clients who've missed
     * appointments before (deposit_no_show_threshold of them); new clients then book without paying.
     */
    public function asksDepositFrom(?Customer $customer): bool
    {
        if ($this->deposit_no_show_threshold < 1 || $customer?->always_deposit) {
            return true;
        }

        return $customer?->exists && $customer->noShowCount() >= $this->deposit_no_show_threshold;
    }

    /** The client record for an email address at this shop, if they've booked before. */
    public function customerByEmail(?string $email): ?Customer
    {
        $email = strtolower(trim((string) $email));

        return $email === '' ? null : $this->customers()->where('email', $email)->first();
    }

    /** Deposit (minor units) on a booking costing $price (a service plus any extras). */
    public function depositForPrice(int $price): int
    {
        if (! $this->canTakePayments()) {
            return 0;
        }

        $amount = match ($this->deposit_type) {
            DepositType::None => 0,
            DepositType::Fixed => $this->deposit_value,
            DepositType::Percent => (int) round($price * min($this->deposit_value, 100) / 100),
            DepositType::Full => $price,
            DepositType::Card => 0,   // nothing up front: a card is saved instead (see takesCards)
        };

        $amount = min($amount, $price);

        // Stripe's minimum charge is roughly 30p / 50c; below that, skip the deposit.
        return $amount >= config('booking.minimum_charge') ? $amount : 0;
    }

    /** "Save card only": clients save a card when they book online, for no-show and late fees. */
    public function takesCards(): bool
    {
        return $this->deposit_type === DepositType::Card && $this->canTakePayments();
    }

    /**
     * A fee (minor units) for a booking costing $price: 'no_show', 'late_cancel' or 'late_arrival'.
     * Never more than the booking costs; 0 if the fee is off or below Stripe's minimum charge.
     */
    public function feeFor(string $type, int $price): int
    {
        $value = (int) ($this->{"{$type}_fee_value"} ?? 0);

        $amount = $this->{"{$type}_fee_type"} === 'percent'
            ? (int) round($price * min($value, 100) / 100)
            : $value;

        $amount = min($amount, $price);

        return $amount >= config('booking.minimum_charge') ? $amount : 0;
    }

    /**
     * The fees in plain words, for clients: ['no_show' => '£10', 'late_cancel' => '50% of the price'].
     * Only the ones that are switched on.
     *
     * @return array<string, string>
     */
    public function feeTerms(): array
    {
        $terms = [];

        foreach (array_keys(\App\Models\BookingFee::TYPES) as $type) {
            $value = (int) $this->{"{$type}_fee_value"};
            if ($value > 0) {
                $terms[$type] = $this->{"{$type}_fee_type"} === 'percent'
                    ? min($value, 100).'% of the price'
                    : $this->formatMoney($value);
            }
        }

        return $terms;
    }

    /**
     * Deposits are only taken once the shop's own Stripe account is connected and can take
     * payments, so clients' money always goes straight to the business, never to the platform.
     */
    public function canTakePayments(): bool
    {
        return filled(config('services.stripe.secret')) && $this->stripe_account_id && $this->stripe_charges_enabled;
    }

    public function formatMoney(int $minor): string
    {
        return Money::format($minor, $this->currency);
    }

    public function fullAddress(): string
    {
        return collect([$this->address_line1, $this->address_line2, $this->city, $this->postcode])->filter()->implode(', ');
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    public function initials(): string
    {
        return Str::of($this->name)->explode(' ')->take(2)->map(fn ($w) => Str::upper(Str::substr($w, 0, 1)))->implode('');
    }

    public const DEFAULT_BRAND_COLOR = '#18181b';

    /** The shop's accent colour on its website (buttons, highlights). */
    public function brandColor(): string
    {
        return $this->site()->brandColor;
    }

    /** Black or white, whichever reads better on top of the brand colour. */
    public function brandForeground(): string
    {
        return Color::readableOn($this->brandColor());
    }

    /** The website visitors see, or the owner's unpublished draft. */
    public function site(bool $draft = false): ShopSite
    {
        return ShopSite::fromArray($draft ? ($this->site_draft ?? $this->site) : $this->site, $this);
    }

    public function hasUnpublishedSiteChanges(): bool
    {
        return $this->site_draft !== null && $this->site()->toArray() != $this->site(draft: true)->toArray();
    }

    /** @return array<string, string> label => URL */
    public function socialLinks(): array
    {
        return array_filter([
            'Instagram' => $this->instagram_url,
            'Facebook' => $this->facebook_url,
            'TikTok' => $this->tiktok_url,
        ]);
    }

    public function mapsUrl(): ?string
    {
        $address = collect([$this->name, $this->fullAddress()])->filter()->implode(', ');

        return $this->fullAddress() ? 'https://www.google.com/maps/search/?api=1&query='.urlencode($address) : null;
    }

    /** Public URL of the shop's site: its subdomain when enabled, otherwise /book/{slug}. */
    public function bookingUrl(array $query = []): string
    {
        return static::urlForSlug($this->slug, $query);
    }

    /** A link straight to booking one service: sharp-fade.example.com/book/skin-fade. */
    public function serviceUrl(Service $service): string
    {
        return config('booking.shop_domain')
            ? route('shop.service', ['shop' => $this->slug, 'serviceSlug' => $service->urlSlug()])
            : route('shop.show.service', ['shop' => $this->slug, 'serviceSlug' => $service->urlSlug()]);
    }

    /** A service's own page on the shop's website, with its details: sharp-fade.example.com/services/skin-fade. */
    public function servicePageUrl(Service $service): string
    {
        return config('booking.shop_domain')
            ? route('shop.service-page', ['shop' => $this->slug, 'serviceSlug' => $service->urlSlug()])
            : route('shop.service-page.main', ['shop' => $this->slug, 'serviceSlug' => $service->urlSlug()]);
    }

    /** The same, as a path on the shop's own site (for coming back after logging in). */
    public function servicePath(Service $service): string
    {
        return parse_url($this->serviceUrl($service), PHP_URL_PATH);
    }

    /** The bookable service a link's slug points to ("skin-fade", or "skin-fade-12" when two share a name). */
    public function serviceForSlug(string $slug): ?Service
    {
        $services = $this->services()->active()->bookableAlone()->get();

        if (preg_match('/-(\d+)$/', $slug, $m) && ($byId = $services->firstWhere('id', (int) $m[1])) && $byId->urlSlug() === $slug) {
            return $byId;
        }

        return $services->first(fn (Service $s) => Str::slug($s->name) === $slug);
    }

    /**
     * Link to the owner's unpublished draft, for the website builder's preview.
     * Signed rather than login-based: the preview runs in a frame on the shop's
     * subdomain, where the owner's login cookie may not be sent.
     */
    public function previewUrl(): string
    {
        // On the subdomain even for a shop on its own domain: the signature is for the address it's made with.
        return \App\Services\CustomDomains::withoutRewriting(fn () => URL::temporarySignedRoute(
            config('booking.shop_domain') ? 'shop.site' : 'shop.show',
            now()->addHours(12),
            ['shop' => $this->slug, 'preview' => 'draft'],
        ));
    }

    public static function urlForSlug(string $slug, array $query = []): string
    {
        return config('booking.shop_domain')
            ? route('shop.site', ['shop' => $slug] + $query)
            : route('shop.show', ['shop' => $slug] + $query);
    }

    /**
     * Log in on the shop's own website (or the main site without subdomains).
     * $return is a path on the shop's site to come back to afterwards.
     */
    public function loginUrl(?string $return = null): string
    {
        return \Illuminate\Support\Facades\Route::has('shop.login')
            ? route('shop.login', ['shop' => $this->slug] + ($return ? ['return' => $return] : []))
            : \App\Support\MainSite::route('login');
    }

    /** The signed-in client's bookings with this shop, on its own website. */
    public function myBookingsUrl(): string
    {
        return \Illuminate\Support\Facades\Route::has('shop.my-bookings')
            ? route('shop.my-bookings', ['shop' => $this->slug])
            : \App\Support\MainSite::route('my-bookings');
    }

    /** Slugs double as subdomains, so they must be valid DNS labels. */
    public static function slugRules(?int $ignoreId = null): array
    {
        return [
            'required', 'string', 'min:3', 'max:50',
            'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/',
            \Illuminate\Validation\Rule::unique('shops', 'slug')->ignore($ignoreId),
            \Illuminate\Validation\Rule::notIn(config('booking.reserved_slugs')),
        ];
    }
}
