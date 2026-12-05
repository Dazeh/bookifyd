<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A published version of a shop's website, kept so the owner can go back to it. */
class SiteVersion extends Model
{
    /** How many published versions each shop keeps. */
    public const KEEP = 20;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['site' => 'array'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Record what was just published, and forget the oldest beyond KEEP. */
    public static function record(Shop $shop, array $site, ?User $user): self
    {
        $version = static::create(['shop_id' => $shop->id, 'user_id' => $user?->id, 'site' => $site]);

        $keep = static::where('shop_id', $shop->id)->latest('id')->take(self::KEEP)->pluck('id');
        static::where('shop_id', $shop->id)->whereNotIn('id', $keep)->delete();

        return $version;
    }
}
