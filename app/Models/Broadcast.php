<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An email from the admin area to a group of shop owners. */
class Broadcast extends Model
{
    public const AUDIENCES = [
        'all' => 'All shop owners',
        'trialing' => 'Owners of shops on a trial',
        'active' => 'Owners of paying shops',
        'grace' => 'Owners whose payment failed',
        'none' => 'Owners without a subscription',
        'free' => 'Owners of free shops',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Owners in an audience who haven't unsubscribed, each once however many shops they own. */
    public static function recipients(string $audience): Builder
    {
        $shops = Shop::query()->when($audience !== 'all', fn ($q) => $q->inBillingState($audience))->select('owner_id');

        return User::whereIn('id', $shops)->whereNull('email_opt_out_at');
    }
}
