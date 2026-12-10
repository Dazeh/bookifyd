<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A no-show, late cancellation or late arrival fee charged to a client's saved card. */
class BookingFee extends Model
{
    public const TYPES = [
        'no_show' => 'No-show fee',
        'late_cancel' => 'Late cancellation fee',
        'late_arrival' => 'Late arrival fee',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'refunded_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::TYPES[$this->type] ?? 'Fee';
    }

    public function formattedAmount(): string
    {
        return Money::format($this->amount, $this->currency);
    }
}
