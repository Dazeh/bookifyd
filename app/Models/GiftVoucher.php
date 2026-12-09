<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A gift voucher bought on a shop's website. See App\Services\GiftVouchers. */
class GiftVoucher extends Model
{
    public const PENDING = 'pending';
    public const ACTIVE = 'active';
    public const REFUNDED = 'refunded';
    public const CANCELLED = 'cancelled';

    /** No 0/O, 1/I/L: codes are read out over the counter and typed from paper. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const CODE_LENGTH = 12;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'balance' => 'integer',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (GiftVoucher $voucher) {
            $voucher->uuid ??= (string) Str::uuid();
            $voucher->code ??= static::newCode();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function uses(): HasMany
    {
        return $this->hasMany(GiftVoucherUse::class)->latest('id');
    }

    public static function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (static::where('code', $code)->exists());

        return $code;
    }

    /** "7kq2-m9xd hp4r" → "7KQ2M9XDHP4R", as stored. */
    public static function normaliseCode(?string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code));
    }

    /** A voucher of this shop by its code, however it was typed. */
    public static function findForShop(Shop $shop, ?string $code): ?self
    {
        $code = static::normaliseCode($code);

        return $code === '' ? null : static::where('shop_id', $shop->id)->where('code', $code)->first();
    }

    /** As printed: 7KQ2-M9XD-HP4R. */
    public function displayCode(): string
    {
        return implode('-', str_split($this->code, 4));
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** Paid for, not expired or refunded, with money left on it. */
    public function isUsable(): bool
    {
        return $this->status === self::ACTIVE && $this->balance > 0 && ! $this->isExpired();
    }

    /** Why it can't be used, in words for the person holding it (null when it can). */
    public function problem(): ?string
    {
        return match (true) {
            $this->status === self::PENDING => 'This voucher hasn\'t been paid for.',
            $this->status === self::REFUNDED, $this->status === self::CANCELLED => 'This voucher has been cancelled.',
            $this->isExpired() => 'This voucher expired on '.$this->expires_at->timezone($this->shop->timezone)->format('j F Y').'.',
            $this->balance <= 0 => 'This voucher has been used up.',
            default => null,
        };
    }

    /** Never used: the whole amount is still on it (so it can be refunded). */
    public function isUnused(): bool
    {
        return $this->status === self::ACTIVE && $this->balance === $this->amount;
    }

    /** Who it's for, for lists: the recipient, or the buyer when it's for themselves. */
    public function holderName(): string
    {
        return $this->recipient_name ?: $this->buyer_name;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->status === self::PENDING => 'Not paid',
            $this->status === self::REFUNDED => 'Refunded',
            $this->status === self::CANCELLED => 'Cancelled',
            $this->balance <= 0 => 'Used up',
            $this->isExpired() => 'Expired',
            $this->balance < $this->amount => 'Part used',
            default => 'Active',
        };
    }

    /** The printable voucher: an unguessable link on the main site. */
    public function url(): string
    {
        return \App\Support\MainSite::route('voucher.show', $this);
    }
}
