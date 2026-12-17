<?php

namespace App\Models;

use App\Services\BillingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A code a business enters when it subscribes, e.g. LAUNCH20 for 20% off its first 3 months. */
class SignupCode extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'percent_off' => 'integer',
            'months' => 'integer',
            'expires_on' => 'date',
            'max_uses' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** Codes are matched without caring about case or spaces: "launch 20" finds LAUNCH20. */
    public static function normalise(?string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $code));
    }

    public static function findByCode(?string $code): ?self
    {
        $code = self::normalise($code);

        return $code === '' ? null : self::where('code', $code)->first();
    }

    public function shops(): HasMany
    {
        return $this->hasMany(Shop::class);
    }

    /** "20% off your first 3 months". */
    public function label(): string
    {
        return BillingService::offerLabel($this->percent_off, $this->months);
    }

    /** Why it can't be used right now, for the person typing it in; null if it can. */
    public function problem(): ?string
    {
        return match (true) {
            ! $this->is_active => 'That code has ended.',
            $this->expires_on && $this->expires_on->endOfDay()->isPast() => 'That code ended on '.$this->expires_on->format('j F Y').'.',
            $this->max_uses !== null && $this->shops()->count() >= $this->max_uses => 'That code has been used up.',
            default => null,
        };
    }
}
