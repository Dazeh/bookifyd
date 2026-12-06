<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

/** One email sent, or one that couldn't be sent. Written by App\Listeners\LogEmails. */
class EmailLog extends Model
{
    protected $table = 'email_log';

    public const UPDATED_AT = null;

    /** How long entries are kept. */
    public const KEEP_DAYS = 90;

    protected $guarded = [];

    protected $hidden = ['payload'];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** "BookingConfirmed" → "Booking confirmed". */
    public function typeLabel(): string
    {
        return ucfirst(strtolower(trim(preg_replace('/(?<!^)[A-Z]/', ' $0', class_basename($this->notification)))));
    }

    public function canResend(): bool
    {
        return filled($this->payload);
    }

    /** Send the same email again, to the same person. */
    public function resend(): void
    {
        $notification = unserialize($this->payload, ['allowed_classes' => true]);
        if (property_exists($notification, 'emailOnly')) {
            $notification->emailOnly = true;   // the email again, not another text
        }

        if (! $this->notifiable_type) {
            Notification::route('mail', $this->to)->notify($notification);

            return;
        }

        $notifiable = $this->notifiable_type::find($this->notifiable_id);
        abort_unless($notifiable, 404, 'That person no longer exists.');
        $notifiable->notify($notification);
    }

    public static function isAnonymous(object $notifiable): bool
    {
        return $notifiable instanceof AnonymousNotifiable;
    }
}
