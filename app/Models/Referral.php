<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One business signing up through another's invite link. */
class Referral extends Model
{
    /** How long an invite link click is remembered before they sign up. */
    public const COOKIE = 'referral';

    public const COOKIE_DAYS = 60;

    protected $fillable = ['referrer_shop_id', 'referred_shop_id'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['rewarded_at' => 'datetime', 'credit_amount' => 'integer'];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'referrer_shop_id');
    }

    public function referred(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'referred_shop_id');
    }

    public function isRewarded(): bool
    {
        return $this->status === 'rewarded';
    }
}
