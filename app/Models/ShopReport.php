<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A visitor's "Report this business". */
class ShopReport extends Model
{
    public const REASONS = [
        'misleading' => 'Fake or misleading business',
        'scam' => 'Scam or fraud',
        'inappropriate' => 'Offensive or inappropriate content',
        'copyright' => 'Uses my photos or content without permission',
        'other' => 'Something else',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }
}
