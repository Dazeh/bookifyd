<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Every text message sent (or held back by the monthly allowance). Admin → Texts. */
class SmsLog extends Model
{
    protected $table = 'sms_log';

    protected $guarded = ['id'];

    /** After this, the number and message are cleared; the counts stay for the monthly totals. */
    public const KEEP_DETAILS_DAYS = 90;

    /** Statuses that used up a text (everything Twilio accepted). */
    public const SENT = ['sent', 'delivered', 'undelivered', 'failed_after_send'];

    public const STATUS_LABELS = [
        'sent' => 'Sent',
        'delivered' => 'Delivered',
        'undelivered' => 'Not delivered',
        'failed_after_send' => 'Failed',
        'failed' => 'Refused',
        'over_limit' => 'Over allowance',
    ];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** Texts that count towards a shop's allowance (and cost money). */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->whereIn('status', self::SENT);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst($this->status);
    }
}
