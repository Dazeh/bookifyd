<?php

namespace App\Models;

use App\Enums\DepositType;
use App\Support\Color;
use App\Support\Money;
use App\Support\ShopSite;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class Shop extends Model
{
    use HasFactory;

    protected $guarded = ['id', 'owner_id', 'stripe_account_id', 'stripe_charges_enabled'];

    // Mirror the column defaults so a freshly created shop has them before it is reloaded.
    protected $attributes = [
        'deposit_type' => 'none',
        'deposit_value' => 0,
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'allow_staff_selection' => 'boolean',
            'stripe_charges_enabled' => 'boolean',
            'deposit_type' => DepositType::class,
            'site' => 'array',
            'site_draft' => 'array',
        ];
    }

    public const BUSINESS_TYPES = [
        'barber' => 'Barbershop',
        'hair_salon' => 'Hair salon',
        'unisex' => 'Unisex salon',
        'beauty' => 'Beauty & grooming',
    ];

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

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    /** Deposit (minor units) a customer must pay online for the given service. */
    public function depositFor(Service $service): int
    {
        if (! $this->canTakePayments()) {
            return 0;
        }

        $amount = match ($this->deposit_type) {
            DepositType::None => 0,
            DepositType::Fixed => $this->deposit_value,
            DepositType::Percent => (int) round($service->price * min($this->deposit_value, 100) / 100),
            DepositType::Full => $service->price,
        };

        $amount = min($amount, $service->price);

        // Stripe's minimum charge is roughly 30p / 50c; below that, skip the deposit.
        return $amount >= config('booking.minimum_charge') ? $amount : 0;
    }

    /** Online payments are possible when the platform has Stripe keys configured. */
    public function canTakePayments(): bool
    {
        return filled(config('services.stripe.secret'));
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

    /**
     * Link to the owner's unpublished draft, for the website builder's preview.
     * Signed rather than login-based: the preview runs in a frame on the shop's
     * subdomain, where the owner's login cookie may not be sent.
     */
    public function previewUrl(): string
    {
        return URL::temporarySignedRoute(
            config('booking.shop_domain') ? 'shop.site' : 'shop.show',
            now()->addHours(12),
            ['shop' => $this->slug, 'preview' => 'draft'],
        );
    }

    public static function urlForSlug(string $slug, array $query = []): string
    {
        return config('booking.shop_domain')
            ? route('shop.site', ['shop' => $slug] + $query)
            : route('shop.show', ['shop' => $slug] + $query);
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
