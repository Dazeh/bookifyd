<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A client's membership: a Stripe subscription on the shop's own account (App\Services\Memberships).
 * While it's active, bookings for the services it covers are paid by it (up to its visits a month),
 * and other bookings get its discount.
 */
class Membership extends Model
{
    public const PENDING = 'pending';
    public const ACTIVE = 'active';
    public const PAST_DUE = 'past_due';
    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'service_ids' => 'array',
            'cancel_at_period_end' => 'boolean',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class, 'membership_plan_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** Paid up: active and inside the period it's paid for. A failed payment pauses the benefits. */
    public function isActive(): bool
    {
        return $this->status === self::ACTIVE && $this->current_period_end?->isFuture();
    }

    public function covers(Service $service): bool
    {
        return in_array($service->id, $this->service_ids ?? [], true);
    }

    /** The month a time falls in, counted from when they joined: [start, end). */
    public function periodFor(CarbonInterface $when): array
    {
        $start = $this->current_period_start->copy();
        while ($start->copy()->addMonthNoOverflow()->lte($when)) {
            $start = $start->addMonthNoOverflow();
        }
        while ($start->gt($when)) {
            $start = $start->subMonthNoOverflow();
        }

        return [$start, $start->copy()->addMonthNoOverflow()];
    }

    /** Covered visits booked in the month $when falls in (cancelled ones don't count). */
    public function visitsUsed(CarbonInterface $when): int
    {
        [$from, $to] = $this->periodFor($when);

        return $this->bookings()->where('membership_covered', true)
            ->where('status', '!=', 'cancelled')->whereBetween('starts_at', [$from, $to->copy()->subSecond()])->count();
    }

    /**
     * What this membership pays toward a booking of $service (plus extras worth $extrasPrice) at $when.
     *
     * @return array{amount: int, covered: bool}
     */
    public function benefitFor(Service $service, int $extrasPrice, CarbonInterface $when): array
    {
        // Only while it's paid, and not past the end of a cancelled one.
        if (! $this->isActive() || ($this->cancel_at_period_end && $when->gte($this->current_period_end))) {
            return ['amount' => 0, 'covered' => false];
        }

        $discount = fn (int $price) => (int) round($price * $this->discount_percent / 100);

        if ($this->covers($service) && ($this->visits === null || $this->visitsUsed($when) < $this->visits)) {
            return ['amount' => (int) $service->price + $discount($extrasPrice), 'covered' => true];
        }

        return ['amount' => $discount((int) $service->price + $extrasPrice), 'covered' => false];
    }

    /** @return string[] e.g. ["Unlimited Haircut", "10% off everything else"] */
    public static function describe(Shop $shop, ?array $serviceIds, ?int $visits, int $discount): array
    {
        $names = $serviceIds ? $shop->services()->whereIn('id', $serviceIds)->orderBy('name')->pluck('name')->implode(', ') : '';
        $lines = [];
        if ($names !== '') {
            $lines[] = ($visits === null ? 'Unlimited ' : $visits.' × ').$names.' a month';
        }
        if ($discount > 0) {
            $lines[] = $discount.'% off '.($names !== '' ? 'everything else' : 'everything');
        }

        return $lines;
    }

    public function benefits(): array
    {
        return self::describe($this->shop, $this->service_ids, $this->visits, $this->discount_percent);
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->status === self::ACTIVE && $this->cancel_at_period_end => 'Ends '.$this->current_period_end?->format('j M Y'),
            $this->status === self::ACTIVE => 'Active',
            $this->status === self::PAST_DUE => 'Payment failed',
            $this->status === self::CANCELLED => 'Ended',
            default => 'Not started',
        };
    }
}
