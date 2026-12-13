<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A monthly plan a shop sells, like "Unlimited trims, £35 a month". Joined online as a Membership. */
class MembershipPlan extends Model
{
    protected $guarded = ['id', 'shop_id'];

    protected function casts(): array
    {
        return ['service_ids' => 'array', 'is_active' => 'boolean'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** "2 Haircuts a month, then 10% off everything" */
    public function benefits(): array
    {
        return Membership::describe($this->shop, $this->service_ids, $this->visits, $this->discount_percent);
    }
}
