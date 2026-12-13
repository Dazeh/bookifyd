<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A prepaid bundle a shop sells, like "5 haircuts for £80". Sold to a client as a CustomerPackage. */
class Package extends Model
{
    protected $guarded = ['id', 'shop_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** What the client saves against paying for each visit. */
    public function savingAmount(): int
    {
        return max(0, (int) $this->service?->price * $this->sessions - $this->price);
    }

    /** "5 × Haircut · £80" */
    public function summary(): string
    {
        return $this->sessions.' × '.$this->service?->name.' · '.$this->shop->formatMoney($this->price);
    }
}
