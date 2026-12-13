<?php

namespace App\Models;

use App\Services\BillingService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Staff extends Model
{
    use HasFactory;

    protected $table = 'staff';

    protected $guarded = ['id', 'shop_id'];

    /** Extra barbers are billed per head, so keep the subscription in step with the team. */
    protected static function booted(): void
    {
        $sync = function (Staff $staff) {
            DB::afterCommit(function () use ($staff) {
                try {
                    app(BillingService::class)->syncBarbers($staff->shop()->first());
                } catch (\Throwable $e) {
                    // Never block a team change on Stripe; the next change (or webhook) catches up.
                    report($e);
                }
            });
        };

        static::saved(function (Staff $staff) use ($sync) {
            if ($staff->wasRecentlyCreated || $staff->wasChanged(['is_active', 'is_bookable'])) {
                $sync($staff);
            }
        });
        static::deleted($sync);
        static::deleted(fn (Staff $staff) => $staff->avatar_path && Storage::disk('public')->delete($staff->avatar_path));
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_bookable' => 'boolean',
            'calendar_feed_url' => 'encrypted',
            'calendar_synced_at' => 'datetime',
            'invited_at' => 'datetime',
            'daily_email' => 'boolean',
            'daily_email_sent_on' => 'date',
        ];
    }

    /** How long an emailed team invite link keeps working. */
    public const INVITE_DAYS = 14;

    /**
     * The link in their invite email. It carries a fingerprint of the email it was sent to,
     * so changing their email makes older links stop working.
     */
    public function inviteUrl(): string
    {
        return \App\Support\MainSite::url(\Illuminate\Support\Facades\URL::temporarySignedRoute(
            'team.join', now()->addDays(self::INVITE_DAYS), ['staff' => $this->id, 'for' => $this->inviteFingerprint()], absolute: false,
        ));
    }

    public function inviteFingerprint(): string
    {
        return substr(hash_hmac('sha256', strtolower((string) $this->email), config('app.key')), 0, 16);
    }

    /** Email them a link to set up their login (or, if they have one, to sign in and see the diary). */
    public function sendInvite(): void
    {
        abort_unless($this->email, 422, 'Add their email first.');

        \Illuminate\Support\Facades\Notification::route('mail', $this->email)->notify(new \App\Notifications\TeamInvite($this));
        $this->forceFill(['invited_at' => now()])->save();
    }

    /** Invited, but hasn't set up their login yet. */
    public function invitePending(): bool
    {
        return $this->invited_at && ! $this->user_id;
    }

    /** Busy times from their own calendar (see App\Services\CalendarSync). */
    public function busyTimes(): HasMany
    {
        return $this->hasMany(CalendarBusyTime::class);
    }

    /** The private address of a calendar of their bookings, to subscribe to in Google, Apple or Outlook. */
    public function bookingsFeedUrl(): string
    {
        if (! $this->calendar_token) {
            $this->forceFill(['calendar_token' => \Illuminate\Support\Str::random(40)])->save();
        }

        return \App\Support\MainSite::route('calendar.feed', $this->calendar_token);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class);
    }

    public function workingHours(): HasMany
    {
        return $this->hasMany(WorkingHour::class)->orderBy('day_of_week')->orderBy('starts_at');
    }

    public function timeOff(): HasMany
    {
        return $this->hasMany(TimeOff::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function scopeBookable($query)
    {
        return $query->where('is_active', true)->where('is_bookable', true);
    }

    public function isBookableNow(): bool
    {
        return $this->is_active && $this->is_bookable;
    }

    public function isManager(): bool
    {
        return $this->role === 'manager';
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null;
    }

    /** Swap in a new profile picture (or none), tidying away the old file. */
    public function replaceAvatar(?UploadedFile $file): void
    {
        $old = $this->avatar_path;
        $this->update(['avatar_path' => $file ? \App\Support\ImageUpload::store($file, 'avatars', 800) : null]);

        if ($old && $old !== $this->avatar_path) {
            Storage::disk('public')->delete($old);
        }
    }

    /** Profile links that are filled in: label => url. */
    public function socialLinks(): array
    {
        return array_filter([
            'Instagram' => $this->instagram_url,
            'Facebook' => $this->facebook_url,
            'TikTok' => $this->tiktok_url,
        ]);
    }

    public function initials(): string
    {
        return Str::of($this->name)->explode(' ')->take(2)->map(fn ($w) => Str::upper(Str::substr($w, 0, 1)))->implode('');
    }
}
