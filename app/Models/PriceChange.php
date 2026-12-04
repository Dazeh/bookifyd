<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceChange extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'effective_at' => 'datetime',
            'applied_at' => 'datetime',
            'notified_shop_ids' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Waiting to move existing subscribers onto the new prices. */
    public function scopePending($query)
    {
        return $query->where('applies_to', 'everyone')->whereNull('applied_at');
    }

    /** The pending change a shop has been told about, if any. */
    public static function pendingFor(Shop $shop): ?self
    {
        return static::pending()->whereJsonContains('notified_shop_ids', $shop->id)->orderBy('effective_at')->first();
    }

    public function money(int $minor): string
    {
        return Money::format($minor, $this->currency);
    }
}
