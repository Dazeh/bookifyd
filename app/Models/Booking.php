<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Booking extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'deposit_paid_at' => 'datetime',
            'hold_expires_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'review_requested_at' => 'datetime',
            'rebook_sent_at' => 'datetime',
            'text_reminder' => 'boolean',
            'card_required' => 'boolean',
            'card_saved_at' => 'datetime',
            'photos' => 'array',
            'answers' => 'array',
            'membership_covered' => 'boolean',
            'paid_at' => 'datetime',
            'status' => BookingStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Booking $booking) {
            $booking->uuid ??= (string) Str::uuid();
            $booking->reference ??= static::generateReference();
        });

        static::deleting(fn (Booking $booking) => \App\Support\BookingPhotos::delete($booking));
    }

    public static function generateReference(): string
    {
        do {
            $ref = Str::upper(Str::random(8));
        } while (static::where('reference', $ref)->exists());

        return $ref;
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** Bookings that currently occupy diary time (expired payment holds excluded). */
    public function scopeBlocking(Builder $query): Builder
    {
        return $query->whereIn('status', BookingStatus::blocking())
            ->where(fn ($q) => $q->where('status', '!=', BookingStatus::PendingPayment->value)
                ->orWhere('hold_expires_at', '>', now()));
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('starts_at', '>=', now())->orderBy('starts_at');
    }

    /** End of the time this booking blocks, including clean-up buffer. */
    public function blockedUntil(): Carbon
    {
        return $this->ends_at->copy()->addMinutes($this->buffer_minutes);
    }

    public function localStart(): Carbon
    {
        return $this->starts_at->copy()->setTimezone($this->shop->timezone);
    }

    public function localEnd(): Carbon
    {
        return $this->ends_at->copy()->setTimezone($this->shop->timezone);
    }

    public function isActive(): bool
    {
        return in_array($this->status, [BookingStatus::Confirmed, BookingStatus::PendingPayment], true);
    }

    /** Whether the customer may still cancel online under the shop's policy. */
    public function customerCanCancel(): bool
    {
        return $this->isActive()
            && $this->starts_at->isFuture()
            && now()->addHours($this->shop->cancellation_notice_hours)->lte($this->starts_at);
    }

    public function extras(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BookingExtra::class)->orderBy('id');
    }

    /** Whether part of the price is still to be agreed (a "Price TBC" service or extra). */
    public function priceIsTbc(): bool
    {
        return (bool) $this->service?->price_tbc
            || $this->extras->contains(fn (BookingExtra $extra) => (bool) $extra->service?->price_tbc);
    }

    /** "£25", or "TBC" / "£25 + TBC" while some of it is still to be agreed. */
    public function formattedPrice(): string
    {
        if ($this->priceIsTbc()) {
            return $this->price > 0 ? $this->shop->formatMoney($this->price).' + TBC' : 'TBC';
        }

        return $this->shop->formatMoney((int) $this->price);
    }

    /** "Skin fade + Beard trim": the main service and any extras. */
    public function serviceSummary(): string
    {
        return collect([$this->service?->name])->merge($this->extras->pluck('name'))->filter()->implode(' + ');
    }

    /** Minutes booked: the main service plus extras. */
    public function durationMinutes(): int
    {
        return (int) $this->starts_at->diffInMinutes($this->ends_at, absolute: true);
    }

    /** The client whose booking this is: signed in to the account it belongs to. */
    public function belongsToUser(?User $user): bool
    {
        return $user !== null && $this->customer?->user_id === $user->id;
    }

    /** Clients cancel online only when signed in as themselves, and within the shop's notice period. */
    public function canBeCancelledBy(?User $user): bool
    {
        return $this->belongsToUser($user) && $this->customerCanCancel();
    }

    /** What's left to pay in the shop: the price, less any gift voucher used and deposit paid. */
    public function balanceDue(): int
    {
        return max(0, $this->price - $this->voucher_amount - $this->package_amount - $this->membership_amount - ($this->deposit_paid_at ? $this->deposit_amount : 0));
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    /** The package a session was used from ("5 haircuts for £80"). */
    public function customerPackage(): BelongsTo
    {
        return $this->belongsTo(CustomerPackage::class);
    }

    /** Clients move it themselves: signed in as themselves, and within the shop's notice period, like cancelling. */
    public function canBeMovedBy(?User $user): bool
    {
        return $this->canBeCancelledBy($user) && $this->service?->is_active && $this->staff?->isBookableNow();
    }

    /** Taken in the shop, through "Take payment" in the calendar. */
    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    /** A tip can be left online: the visit happened in the last fortnight, and none has been paid yet. */
    public function canBeTipped(): bool
    {
        return $this->shop->takesTips()
            && in_array($this->status, [BookingStatus::Confirmed, BookingStatus::Completed], true)
            && $this->starts_at->isPast()
            && $this->starts_at->gt(now()->subDays(14))
            && $this->online_tip === 0;
    }

    /** "Book my usual": the same service with the same person, if both can still be booked. */
    public function bookAgainUrl(): string
    {
        $shop = $this->shop;
        if (! $this->service?->is_active || $this->service->is_add_on_only) {
            return $shop->bookingUrl().'#services';
        }

        $staff = $this->staff?->isBookableNow() ? $this->staff : null;

        return $shop->serviceUrl($this->service).($staff ? '?staff='.$staff->id : '');
    }

    /** Fees charged to the card the client saved (no-show, late cancellation, late arrival). */
    public function fees(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BookingFee::class)->latest('id');
    }

    /** A card the shop can charge a fee to. */
    public function hasCard(): bool
    {
        return $this->card_saved_at !== null && filled($this->stripe_payment_method_id);
    }

    /** "Visa ending 4242" */
    public function cardLabel(): ?string
    {
        return $this->hasCard() ? ucfirst($this->card_brand ?: 'Card').' ending '.$this->card_last4 : null;
    }

    public function giftVoucher(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(GiftVoucher::class);
    }

    public function review(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Review::class);
    }

    /** The client can review it: they came (or it isn't marked otherwise), and not too long ago. */
    public function canBeReviewed(): bool
    {
        return in_array($this->status, [BookingStatus::Confirmed, BookingStatus::Completed], true)
            && $this->starts_at->isPast()
            && $this->starts_at->gt(now()->subDays(Review::OPEN_DAYS));
    }

    public function reviewUrl(?int $rating = null): string
    {
        $query = $rating ? ['rating' => $rating] : [];

        return config('booking.shop_domain')
            ? route('shop.review', ['shop' => $this->shop->slug, 'booking' => $this, ...$query])
            : route('booking.review', ['booking' => $this, ...$query]);
    }

    /** Download for Apple Calendar, Outlook and others (Google has its own link: googleCalendarUrl()). */
    public function calendarFileUrl(): string
    {
        return \App\Support\MainSite::route('booking.calendar', $this);
    }

    public function googleCalendarUrl(): string
    {
        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $this->serviceSummary().' – '.$this->shop->name,
            'dates' => $this->starts_at->utc()->format('Ymd\THis\Z').'/'.$this->ends_at->utc()->format('Ymd\THis\Z'),
            'details' => 'Booking ref '.$this->reference.' with '.$this->staff->name.'. Manage: '.$this->manageUrl(),
            'location' => $this->shop->fullAddress(),
        ]);
    }

    /** The booking's page, on the shop's own website. */
    public function manageUrl(): string
    {
        return config('booking.shop_domain')
            ? route('shop.booking', ['shop' => $this->shop->slug, 'booking' => $this])
            : route('booking.show', $this);
    }
}
