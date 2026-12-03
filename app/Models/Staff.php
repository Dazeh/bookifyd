<?php

namespace App\Models;

use App\Services\BillingService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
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
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_bookable' => 'boolean',
        ];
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

    public function isManager(): bool
    {
        return $this->role === 'manager';
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->avatar_path) : null;
    }

    public function initials(): string
    {
        return Str::of($this->name)->explode(' ')->take(2)->map(fn ($w) => Str::upper(Str::substr($w, 0, 1)))->implode('');
    }
}
