<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\Staff;
use App\Notifications\TimeAvailable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * "Fill a gap": an empty time today or soon, offered by email to regulars who are due a visit.
 * Only clients who get the shop's follow-up emails (with a link to stop them), at most one
 * offer a week each, and never anyone already booked in or blocked.
 */
class GapFiller
{
    /** At most this many clients per gap, most recent regulars first. */
    public const MAX = 30;

    /** A client gets one of these a week at most. */
    public const REST_DAYS = 7;

    /** Due a visit: their last one was at least this long ago (the shop's "book again" weeks, if set) … */
    public const DEFAULT_WEEKS = 3;

    /** … but not so long ago that they've moved on. */
    public const MAX_MONTHS = 6;

    /** @return Collection<int, Customer> */
    public function recipients(Shop $shop, ?Staff $staff = null): Collection
    {
        $weeks = $shop->rebook_reminder_weeks ?: self::DEFAULT_WEEKS;
        $visited = [BookingStatus::Confirmed->value, BookingStatus::Completed->value];

        // Each client's last visit, if it falls in the window.
        $lastVisits = Booking::where('shop_id', $shop->id)
            ->whereIn('status', $visited)
            ->where('starts_at', '<', now())
            ->selectRaw('customer_id, max(starts_at) as last_visit')
            ->groupBy('customer_id')
            ->havingRaw('max(starts_at) between ? and ?', [now()->subMonths(self::MAX_MONTHS), now()->subWeeks($weeks)])
            ->pluck('last_visit', 'customer_id');

        $booked = Booking::where('shop_id', $shop->id)->blocking()->where('starts_at', '>=', now())->pluck('customer_id')->unique();

        return Customer::where('shop_id', $shop->id)
            ->whereIn('id', $lastVisits->keys()->diff($booked))
            ->whereNull('blocked_at')
            ->whereNull('emails_opt_out_at')
            ->whereNotNull('email')
            ->where(fn ($q) => $q->whereNull('gap_offer_sent_at')->orWhere('gap_offer_sent_at', '<', now()->subDays(self::REST_DAYS)))
            // Clients of this team member first, then the most recent regulars.
            ->get()
            ->filter(fn (Customer $c) => $c->wantsFollowUps())
            ->sortByDesc(fn (Customer $c) => [
                $staff && $c->bookings()->where('staff_id', $staff->id)->exists() ? 1 : 0,
                (string) $lastVisits[$c->id],
            ])
            ->take(self::MAX)
            ->values();
    }

    /** Email the offer. Returns how many it went to. */
    public function send(Shop $shop, Staff $staff, CarbonImmutable $localStart, ?string $offer = null): int
    {
        $recipients = $this->recipients($shop, $staff);

        foreach ($recipients as $customer) {
            $customer->forceFill(['gap_offer_sent_at' => now()])->save();
            $customer->notify(new TimeAvailable($shop, $staff, $localStart, $offer));
        }

        if ($recipients->isNotEmpty()) {
            \App\Models\ActivityLog::record('shop.gap_offered', 'Offered '.$localStart->format('D j M H:i').' with '.$staff->name.' to '.$recipients->count().' clients', $shop);
        }

        return $recipients->count();
    }
}
