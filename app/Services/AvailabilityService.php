<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\CalendarBusyTime;
use App\Models\Service;
use App\Models\Shop;
use App\Models\Staff;
use App\Models\TimeOff;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Works out bookable start times.
 *
 * A staff member's working hours are their own weekly hours if they have any
 * set, otherwise the shop's opening hours. From those windows we remove time
 * off (staff or whole-shop closures), busy times from their own synced calendar
 * and existing bookings (including each booking's clean-up buffer), then step
 * through in slot_interval increments.
 *
 * Extras (add-ons) are done straight after the main service by the same person,
 * so they lengthen the appointment and narrow the staff to those who offer them all.
 */
class AvailabilityService
{
    /**
     * Available start times on a local date.
     *
     * @param  iterable<Service>  $extras  add-ons booked with the service
     * @param  int  $extraMinutes  more time on top (e.g. a booked appointment's extras, when moving it)
     * @return array<string, int[]> "H:i" (shop local time) => ids of staff free at that time
     */
    public function slots(
        Shop $shop,
        Service $service,
        CarbonImmutable|string $date,
        ?Staff $staff = null,
        ?int $ignoreBookingId = null,
        bool $enforceBookingWindow = true,
        iterable $extras = [],
        int $extraMinutes = 0,
    ): array {
        $extras = collect($extras);
        $tz = $shop->timezone;
        $day = ($date instanceof CarbonImmutable ? $date->setTimezone($tz) : CarbonImmutable::parse($date, $tz))->startOfDay();
        $now = CarbonImmutable::now($tz);

        if ($enforceBookingWindow) {
            if ($day->lt($now->startOfDay()) || $day->gt($now->startOfDay()->addDays($shop->max_advance_days))) {
                return [];
            }
        }

        $earliest = $enforceBookingWindow ? $now->addMinutes($shop->min_notice_minutes) : null;

        $staffList = $this->eligibleStaff($shop, $service, $staff, $extras);

        if ($staffList->isEmpty()) {
            return [];
        }

        $staffIds = $staffList->pluck('id')->all();
        $dayStartUtc = $day->utc();
        $dayEndUtc = $day->endOfDay()->utc();

        $hours = WorkingHour::where('shop_id', $shop->id)
            ->where('day_of_week', $day->dayOfWeek)
            ->where(fn ($q) => $q->whereNull('staff_id')->orWhereIn('staff_id', $staffIds))
            ->get();

        $staffWithCustomHours = WorkingHour::where('shop_id', $shop->id)
            ->whereIn('staff_id', $staffIds)
            ->distinct()
            ->pluck('staff_id')
            ->all();

        $bookings = Booking::where('shop_id', $shop->id)
            ->whereIn('staff_id', $staffIds)
            ->blocking()
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->where('starts_at', '<', $dayEndUtc)
            ->where('ends_at', '>', $dayStartUtc->subDay())
            ->get(['id', 'staff_id', 'starts_at', 'ends_at', 'buffer_minutes'])
            ->groupBy('staff_id');

        $timeOff = TimeOff::where('shop_id', $shop->id)
            ->where(fn ($q) => $q->whereNull('staff_id')->orWhereIn('staff_id', $staffIds))
            ->where('starts_at', '<', $dayEndUtc)
            ->where('ends_at', '>', $dayStartUtc)
            ->get();

        // Busy in their own calendar (synced from Google, Apple or Outlook).
        $calendarBusy = CalendarBusyTime::whereIn('staff_id', $staffIds)
            ->where('starts_at', '<', $dayEndUtc)
            ->where('ends_at', '>', $dayStartUtc)
            ->get()
            ->groupBy('staff_id');

        $length = $service->duration_minutes + $extras->sum('duration_minutes') + $extraMinutes;
        // One clean-up at the end of the appointment: the longest of the services booked.
        $blockLength = $length + max($service->buffer_minutes, (int) $extras->max('buffer_minutes'));
        $interval = max(5, $shop->slot_interval);
        $slots = [];

        foreach ($staffList as $member) {
            $windows = in_array($member->id, $staffWithCustomHours, true)
                ? $hours->where('staff_id', $member->id)
                : $hours->whereNull('staff_id');

            $busy = collect($bookings->get($member->id, []))
                ->map(fn (Booking $b) => [$b->starts_at->getTimestamp(), $b->blockedUntil()->getTimestamp()])
                ->merge($timeOff->filter(fn (TimeOff $t) => $t->staff_id === null || $t->staff_id === $member->id)
                    ->map(fn (TimeOff $t) => [$t->starts_at->getTimestamp(), $t->ends_at->getTimestamp()]))
                ->merge(collect($calendarBusy->get($member->id, []))
                    ->map(fn (CalendarBusyTime $t) => [$t->starts_at->getTimestamp(), $t->ends_at->getTimestamp()]))
                ->all();

            foreach ($windows as $window) {
                $windowStart = $day->setTimeFromTimeString($window->starts_at);
                $windowEnd = $day->setTimeFromTimeString($window->ends_at);

                for ($start = $windowStart; $start->addMinutes($length)->lte($windowEnd); $start = $start->addMinutes($interval)) {
                    if ($earliest && $start->lt($earliest)) {
                        continue;
                    }

                    $s = $start->getTimestamp();
                    $e = $start->addMinutes($blockLength)->getTimestamp();

                    if ($this->overlapsAny($s, $e, $busy)) {
                        continue;
                    }

                    $slots[$start->format('H:i')][] = $member->id;
                }
            }
        }

        ksort($slots);

        return $slots;
    }

    /** Whether a specific local start time is free for the given staff member. */
    public function isAvailable(Shop $shop, Service $service, Staff $staff, CarbonImmutable $localStart, ?int $ignoreBookingId = null, bool $enforceBookingWindow = true, int $extraMinutes = 0): bool
    {
        $slots = $this->slots($shop, $service, $localStart, $staff, $ignoreBookingId, $enforceBookingWindow, extraMinutes: $extraMinutes);

        return in_array($staff->id, $slots[$localStart->setTimezone($shop->timezone)->format('H:i')] ?? [], true);
    }

    /**
     * How many free start times each of the given local dates has.
     *
     * @param  CarbonImmutable[]  $dates
     * @return array<string, int> "Y-m-d" => free times
     */
    public function freeTimesByDay(Shop $shop, Service $service, array $dates, ?Staff $staff = null, iterable $extras = []): array
    {
        $result = [];

        foreach ($dates as $date) {
            $result[$date->format('Y-m-d')] = count($this->slots($shop, $service, $date, $staff, extras: $extras));
        }

        return $result;
    }

    /**
     * How busy a day looks to clients, from its free times: 'lots', 'some' or 'few' (null when full).
     */
    public static function heat(int $freeTimes): ?string
    {
        return match (true) {
            $freeTimes <= 0 => null,
            $freeTimes <= 3 => 'few',
            $freeTimes <= 8 => 'some',
            default => 'lots',
        };
    }

    /**
     * Working windows for each staff member on a local date (for the diary view).
     *
     * @param  Collection<int, Staff>  $staff
     * @return array<int, array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>> staff id => windows
     */
    public function workingWindows(Shop $shop, Collection $staff, CarbonImmutable $day): array
    {
        $day = $day->setTimezone($shop->timezone)->startOfDay();
        $ids = $staff->pluck('id')->all();

        $rows = WorkingHour::where('shop_id', $shop->id)
            ->where(fn ($q) => $q->whereNull('staff_id')->orWhereIn('staff_id', $ids))
            ->get();

        $result = [];
        foreach ($staff as $member) {
            $own = $rows->where('staff_id', $member->id);
            $source = $own->isNotEmpty() ? $own : $rows->whereNull('staff_id');

            $result[$member->id] = $source->where('day_of_week', $day->dayOfWeek)
                ->map(fn ($w) => [$day->setTimeFromTimeString($w->starts_at), $day->setTimeFromTimeString($w->ends_at)])
                ->values()
                ->all();
        }

        return $result;
    }

    /** Staff who can perform the service and every extra (optionally a single requested person). */
    public function eligibleStaff(Shop $shop, Service $service, ?Staff $staff = null, iterable $extras = []): Collection
    {
        $query = $service->staff()
            ->where('staff.shop_id', $shop->id)
            ->bookable()
            ->when($staff, fn ($q) => $q->whereKey($staff->id));

        foreach ($extras as $extra) {
            $query->whereHas('services', fn ($q) => $q->whereKey($extra->id));
        }

        return $query
            ->orderBy('sort_order')
            ->get();
    }

    private function overlapsAny(int $start, int $end, array $intervals): bool
    {
        foreach ($intervals as [$s, $e]) {
            if ($start < $e && $end > $s) {
                return true;
            }
        }

        return false;
    }

    /**
     * The soonest time anyone can book anything, in the next fortnight: for "Next free: today, 14:30"
     * on the shop's website.
     */
    public function nextFree(Shop $shop, int $days = 14): ?CarbonImmutable
    {
        $times = array_filter($this->nextFreeByService($shop, $days));

        return $times ? CarbonImmutable::createFromTimestamp(min($times), $shop->timezone) : null;
    }

    /**
     * The soonest bookable time for each service in the next fortnight, keyed by service id
     * (null if nothing's free). Worked out at most every five minutes per shop, as it checks every service.
     *
     * @return array<int, int|null> service id => Unix timestamp
     */
    public function nextFreeByService(Shop $shop, int $days = 14): array
    {
        return \Illuminate\Support\Facades\Cache::remember("next-free-by-service:{$shop->id}", now()->addMinutes(5), function () use ($shop, $days) {
            $services = $shop->services()->active()->bookableAlone()->get();
            $found = $services->mapWithKeys(fn (Service $service) => [$service->id => null])->all();
            $today = CarbonImmutable::now($shop->timezone)->startOfDay();

            for ($i = 0; $i < min($days, $shop->max_advance_days + 1); $i++) {
                $day = $today->addDays($i);
                $left = $services->filter(fn (Service $service) => $found[$service->id] === null);

                if ($left->isEmpty()) {
                    break;
                }

                foreach ($left as $service) {
                    if ($times = array_keys($this->slots($shop, $service, $day))) {
                        $found[$service->id] = $day->setTimeFromTimeString(min($times))->getTimestamp();
                    }
                }
            }

            return $found;
        });
    }

    /**
     * The next $count free times for a service with anyone, soonest first, in the next fortnight:
     * [['date' => '2027-01-06', 'time' => '14:30'], …]. Worked out at most every five minutes.
     *
     * @return array<int, array{date: string, time: string}>
     */
    public function nextFreeTimes(Shop $shop, Service $service, int $count = 6, int $days = 14): array
    {
        return \Illuminate\Support\Facades\Cache::remember("next-free-times:{$service->id}:$count", now()->addMinutes(5), function () use ($shop, $service, $count, $days) {
            $today = CarbonImmutable::now($shop->timezone)->startOfDay();
            $times = [];

            for ($i = 0; $i < min($days, $shop->max_advance_days + 1) && count($times) < $count; $i++) {
                $day = $today->addDays($i);
                foreach (array_keys($this->slots($shop, $service, $day)) as $time) {
                    $times[] = ['date' => $day->format('Y-m-d'), 'time' => $time];
                    if (count($times) >= $count) {
                        break;
                    }
                }
            }

            return $times;
        });
    }

    /** "today, 14:30", "tomorrow, 09:00" or "Thu 9 Jan, 11:15"; null if nothing's free soon. */
    public function nextFreeLabel(Shop $shop, ?Service $service = null): ?string
    {
        $at = $service
            ? (($ts = $this->nextFreeByService($shop)[$service->id] ?? null) ? CarbonImmutable::createFromTimestamp($ts, $shop->timezone) : null)
            : $this->nextFree($shop);

        if (! $at) {
            return null;
        }

        $today = CarbonImmutable::now($shop->timezone)->startOfDay();
        $day = match (true) {
            $at->isSameDay($today) => 'today',
            $at->isSameDay($today->addDay()) => 'tomorrow',
            default => $at->format('D j M'),
        };

        return $day.', '.$at->format('H:i');
    }
}
