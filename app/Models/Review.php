<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A client's rating of an appointment. Only possible from the booking's own private link, so every review is from a real visit. */
class Review extends Model
{
    protected $guarded = ['id'];

    /** A review can be changed for this long after it's written. */
    public const EDITABLE_DAYS = 14;

    /** How long after an appointment the client can still review it. */
    public const OPEN_DAYS = 60;

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'replied_at' => 'datetime',
            'hidden_at' => 'datetime',
            'featured_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /** How many a business can pick to feature on its website (the reviews section shows up to this many). */
    public const MAX_FEATURED = 6;

    /** Shown on the shop's website (the owner can hide one, e.g. for abusive language; it still counts in the average). */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereNull('hidden_at');
    }

    /** "Pat O." from "Pat O'Brien": enough to be real, not enough to identify. */
    public static function displayName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = $parts[0] ?? '';
        $last = count($parts) > 1 ? mb_strtoupper(mb_substr(end($parts), 0, 1)).'.' : '';

        return mb_substr(trim($first.' '.$last), 0, 60) ?: 'A client';
    }

    public function isEditable(): bool
    {
        return $this->created_at === null || $this->created_at->gt(now()->subDays(self::EDITABLE_DAYS));
    }
}
