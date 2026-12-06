<?php

namespace App\Models;

use App\Support\Impersonation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A shop's timeline and the admin audit log in one: what happened, to which shop or user, and who
 * did it (null for the system and Stripe). While impersonating, the admin is the one recorded.
 */
class ActivityLog extends Model
{
    protected $table = 'activity_log';

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['properties' => 'array', 'by_admin' => 'boolean'];
    }

    public static function record(string $event, string $description, ?Shop $shop = null, ?User $user = null, array $properties = []): self
    {
        $actor = Impersonation::realUser();

        return static::create([
            'actor_id' => $actor?->id,
            'by_admin' => (bool) $actor?->is_admin,
            'shop_id' => $shop?->id,
            'user_id' => $user?->id,
            'event' => $event,
            'description' => mb_substr($description, 0, 500),
            'properties' => $properties ?: null,
        ]);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** "Pat (admin)", "Stripe / system" or the person's name. */
    public function actorLabel(): string
    {
        if (! $this->actor_id) {
            return 'System';
        }

        return ($this->actor?->name ?? 'Deleted user').($this->by_admin ? ' (admin)' : '');
    }
}
