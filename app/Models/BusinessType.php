<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A type of business (Barbershop, Nail salon...). Platform admins add, rename, reorder, hide and
 * remove them (admin → Business types). Shops store the type's key in shops.business_type.
 */
class BusinessType extends Model
{
    private const CACHE_KEY = 'business-types';

    protected $fillable = ['name', 'plural', 'staff_noun', 'sort_order', 'is_active'];

    protected $attributes = ['is_active' => true, 'staff_noun' => 'stylist', 'sort_order' => 0];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (BusinessType $type) {
            $type->key ??= static::uniqueKey($type->name);
        });
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    public static function uniqueKey(string $name): string
    {
        $base = Str::limit(Str::slug($name, '_') ?: 'type', 24, '');
        $key = $base;
        for ($i = 2; static::where('key', $key)->exists(); $i++) {
            $key = $base.'_'.$i;
        }

        return $key;
    }

    /** Every type, in order (cached; cleared whenever one changes). */
    public static function cached(): Collection
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => static::orderBy('sort_order')->orderBy('id')->get());
    }

    /** key => name. Only the ones on offer, unless $withHidden (for showing what existing shops are). */
    public static function names(bool $withHidden = false): array
    {
        return static::cached()->when(! $withHidden, fn ($c) => $c->where('is_active', true))->pluck('name', 'key')->all();
    }

    /** key => plural, for browsing ("Nail salons"). Only the ones on offer. */
    public static function plurals(): array
    {
        return static::cached()->where('is_active', true)->pluck('plural', 'key')->all();
    }

    public static function forKey(?string $key): ?self
    {
        return $key === null ? null : static::cached()->firstWhere('key', $key);
    }

    public function shops()
    {
        return $this->hasMany(Shop::class, 'business_type', 'key');
    }
}
