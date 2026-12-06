<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A banner shown across shop dashboards. */
class Announcement extends Model
{
    public const AUDIENCES = [
        'everyone' => 'Everyone in a shop dashboard',
        'owners' => 'Shop owners only',
        'trialing' => 'Shops on a free trial',
        'active' => 'Paying shops',
    ];

    public const LEVELS = ['info' => 'Information', 'success' => 'Good news', 'warning' => 'Warning'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function isLive(): bool
    {
        return (! $this->starts_at || $this->starts_at->isPast()) && (! $this->ends_at || $this->ends_at->isFuture());
    }

    /** The announcements this person should see in this shop's dashboard. */
    public static function for(Shop $shop, User $user)
    {
        return static::live()->latest()->get()->filter(fn (self $a) => match ($a->audience) {
            'owners' => $shop->owner_id === $user->id,
            'trialing' => $shop->billingState() === 'trialing',
            'active' => $shop->billingState() === 'active',
            default => true,
        })->values();
    }
}
