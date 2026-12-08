<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingExtra;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\SubscriptionPayment;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Earnings figures for a shop's Insights page and the platform admin.
 *
 * "Earned" means bookings that went ahead or are still on: confirmed or completed,
 * by appointment time. Cancellations and no-shows are reported separately.
 * Grouping is done in PHP so it works the same on SQLite and MySQL.
 */
class InsightsService
{
    public const RANGES = ['7d' => '7 days', '30d' => '30 days', '90d' => '90 days', '12m' => '12 months'];

    private const EARNED = [BookingStatus::Confirmed, BookingStatus::Completed];

    private const LOST = [BookingStatus::Cancelled, BookingStatus::NoShow];

    /** Longest custom range, in days. */
    public const MAX_CUSTOM_DAYS = 1100;

    /**
     * The range, the same-length range just before it (for the % changes), and how to group it.
     * A preset runs up to now; 'custom' runs from the start of $from to the end of $to (never past now).
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, prevStart: CarbonImmutable, bucket: string, compare: string}
     */
    public function period(string $range, string $tz, ?string $from = null, ?string $to = null): array
    {
        $now = CarbonImmutable::now($tz);

        if ($range === 'custom' && $from && $to) {
            $start = CarbonImmutable::parse($from, $tz)->startOfDay();
            $end = CarbonImmutable::parse($to, $tz)->endOfDay()->min($now);
            $days = (int) $start->diffInDays($end->startOfDay()) + 1;

            return [
                'start' => $start,
                'end' => $end,
                'prevStart' => $start->subDays($days),
                'bucket' => $days <= 45 ? 'day' : ($days <= 200 ? 'week' : 'month'),
                'compare' => 'vs the '.$days.' '.str('day')->plural($days).' before',
            ];
        }

        [$start, $prevStart, $bucket] = match ($range) {
            '7d' => [$now->subDays(6)->startOfDay(), $now->subDays(13)->startOfDay(), 'day'],
            '90d' => [$now->subDays(89)->startOfDay(), $now->subDays(179)->startOfDay(), 'week'],
            '12m' => [$now->subMonths(11)->startOfMonth(), $now->subMonths(23)->startOfMonth(), 'month'],
            default => [$now->subDays(29)->startOfDay(), $now->subDays(59)->startOfDay(), 'day'],
        };

        return ['start' => $start, 'end' => $now, 'prevStart' => $prevStart, 'bucket' => $bucket, 'compare' => 'vs previous '.(self::RANGES[$range] ?? '30 days')];
    }

    /* ------------------------------------------------------------------ a shop */

    public function forShop(Shop $shop, string $range, ?string $from = null, ?string $to = null): array
    {
        $tz = $shop->timezone;
        $p = $this->period($range, $tz, $from, $to);

        $current = $this->shopBookings($shop, $p['start'], $p['end']);
        $previous = $this->shopBookings($shop, $p['prevStart'], $p['start']);

        $earned = $current->filter(fn ($b) => in_array($b->status, self::EARNED, true));
        $earnedBefore = $previous->filter(fn ($b) => in_array($b->status, self::EARNED, true));
        $lost = $current->filter(fn ($b) => in_array($b->status, self::LOST, true));

        $withExtras = $earned->filter(fn ($b) => $b->extras->isNotEmpty());
        $addOnRevenue = (int) $earned->sum(fn ($b) => $b->extras->sum('price'));
        $addOnBefore = (int) $earnedBefore->sum(fn ($b) => $b->extras->sum('price'));

        $newClients = fn ($from, $to) => Customer::where('shop_id', $shop->id)
            ->where('created_at', '>=', $from->utc())->where('created_at', '<', $to->utc())->count();

        $ahead = Booking::where('shop_id', $shop->id)->where('status', BookingStatus::Confirmed)->where('starts_at', '>', now());

        // Revenue over time.
        $series = $this->emptyBuckets($p['start'], $p['end'], $p['bucket']);
        foreach ($earned as $booking) {
            $key = $this->bucketKey($booking->starts_at->setTimezone($tz), $p['bucket']);
            if (isset($series[$key])) {
                $series[$key]['value'] += $booking->price;
                $series[$key]['count']++;
            }
        }

        // Revenue by service: the main service's share, plus each extra under its own name.
        $serviceNames = $shop->services()->pluck('name', 'id');
        $byService = [];
        foreach ($earned as $booking) {
            $main = $serviceNames[$booking->service_id] ?? 'Removed service';
            $byService[$main] = ($byService[$main] ?? 0) + $booking->price - $booking->extras->sum('price');
            foreach ($booking->extras as $extra) {
                $byService[$extra->name] = ($byService[$extra->name] ?? 0) + $extra->price;
            }
        }

        $staffNames = $shop->staff()->pluck('name', 'id');
        $byStaff = $earned->groupBy('staff_id')
            ->mapWithKeys(fn ($group, $id) => [$staffNames[$id] ?? 'Former team member' => (int) $group->sum('price')])
            ->all();

        $count = $earned->count();
        $revenue = (int) $earned->sum('price');
        $countBefore = $earnedBefore->count();
        $revenueBefore = (int) $earnedBefore->sum('price');

        return [
            'currency' => $shop->currency,
            'period' => $p,
            'revenue' => $revenue,
            'revenueChange' => $this->change($revenue, $revenueBefore),
            'bookings' => $count,
            'bookingsChange' => $this->change($count, $countBefore),
            'average' => $count ? intdiv($revenue, $count) : 0,
            'averageChange' => $this->change($count ? $revenue / $count : 0, $countBefore ? $revenueBefore / $countBefore : 0),
            'addOnRevenue' => $addOnRevenue,
            'addOnChange' => $this->change($addOnRevenue, $addOnBefore),
            'addOnUptake' => $count ? round($withExtras->count() / $count * 100) : 0,
            'newClients' => $newClients($p['start'], $p['end']),
            'newClientsChange' => $this->change($newClients($p['start'], $p['end']), $newClients($p['prevStart'], $p['start'])),
            'lostCount' => $lost->count(),
            'lostValue' => (int) $lost->sum('price'),
            'lostRate' => ($count + $lost->count()) ? round($lost->count() / ($count + $lost->count()) * 100) : 0,
            'aheadValue' => (int) (clone $ahead)->sum('price'),
            'aheadCount' => (clone $ahead)->count(),
            'series' => $this->points($series, $shop->currency, 'booking'),
            'byService' => $this->ranked($byService, $shop->currency),
            'byStaff' => $this->ranked($byStaff, $shop->currency),
            'heatmap' => $this->heatmap($earned, $tz),
        ];
    }

    /** Bookings starting in [from, to), with what's needed for the figures. */
    private function shopBookings(Shop $shop, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Booking::where('shop_id', $shop->id)
            ->where('starts_at', '>=', $from->utc())->where('starts_at', '<', $to->utc())
            ->with(['extras:id,booking_id,name,price'])
            ->get(['id', 'status', 'price', 'starts_at', 'service_id', 'staff_id']);
    }

    /** When appointments happen: earned bookings by weekday (Mon first) and hour. */
    private function heatmap(Collection $bookings, string $tz): array
    {
        if ($bookings->isEmpty()) {
            return ['hours' => [], 'rows' => [], 'max' => 0];
        }

        $grid = [];
        foreach ($bookings as $booking) {
            $local = $booking->starts_at->setTimezone($tz);
            $grid[$local->dayOfWeekIso][$local->hour] = ($grid[$local->dayOfWeekIso][$local->hour] ?? 0) + 1;
        }

        $hours = collect($grid)->flatMap(fn ($row) => array_keys($row));
        $hours = range($hours->min(), $hours->max());
        $rows = [];
        foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $day => $label) {
            $rows[$label] = array_map(fn ($h) => $grid[$day][$h] ?? 0, $hours);
        }

        return ['hours' => $hours, 'rows' => $rows, 'max' => max(array_map('max', $rows))];
    }

    /* ------------------------------------------------------------------ the platform */

    public function forPlatform(string $range, string $currency = 'gbp', ?int $mrr = null, ?string $from = null, ?string $to = null): array
    {
        $tz = 'Europe/London';
        $p = $this->period($range, $tz, $from, $to);
        [$from, $to, $before] = [$p['start']->utc(), $p['end']->utc(), $p['prevStart']->utc()];

        // Subscription income actually paid to the platform.
        $payments = fn ($a, $b) => SubscriptionPayment::where('currency', $currency)->where('paid_at', '>=', $a)->where('paid_at', '<', $b);
        $income = $this->emptyBuckets($p['start'], $p['end'], $p['bucket']);
        foreach ($payments($from, $to)->get(['amount', 'paid_at']) as $payment) {
            $key = $this->bucketKey($payment->paid_at->setTimezone($tz), $p['bucket']);
            if (isset($income[$key])) {
                $income[$key]['value'] += $payment->amount;
                $income[$key]['count']++;
            }
        }

        // What shops took through bookings (in the platform's currency only: amounts in other currencies don't add up).
        $bookings = fn ($a, $b) => Booking::query()
            ->whereIn('status', self::EARNED)
            ->whereHas('shop', fn ($q) => $q->where('currency', $currency)->where('is_demo', false))
            ->where('starts_at', '>=', $a)->where('starts_at', '<', $b);
        $gmv = $this->emptyBuckets($p['start'], $p['end'], $p['bucket']);
        foreach ($bookings($from, $to)->toBase()->select(['price', 'starts_at'])->cursor() as $row) {
            $key = $this->bucketKey(CarbonImmutable::parse($row->starts_at, 'UTC')->setTimezone($tz), $p['bucket']);
            if (isset($gmv[$key])) {
                $gmv[$key]['value'] += $row->price;
                $gmv[$key]['count']++;
            }
        }

        $signups = $this->emptyBuckets($p['start'], $p['end'], $p['bucket']);
        foreach (Shop::real()->where('created_at', '>=', $from)->where('created_at', '<', $to)->pluck('created_at') as $created) {
            $key = $this->bucketKey(CarbonImmutable::parse($created)->setTimezone($tz), $p['bucket']);
            if (isset($signups[$key])) {
                $signups[$key]['value']++;
                $signups[$key]['count']++;
            }
        }

        $topShops = $bookings($from, $to)->selectRaw('shop_id, sum(price) as total')->groupBy('shop_id')
            ->orderByDesc('total')->take(8)->pluck('total', 'shop_id');
        $names = Shop::whereKey($topShops->keys())->pluck('name', 'id');

        $incomeTotal = (int) $payments($from, $to)->sum('amount');
        $gmvTotal = (int) $bookings($from, $to)->sum('price');
        $bookingCount = $bookings($from, $to)->count();
        $newShops = Shop::real()->where('created_at', '>=', $from)->where('created_at', '<', $to)->count();

        return [
            'currency' => $currency,
            'period' => $p,
            'mrr' => $mrr,
            'income' => $incomeTotal,
            'incomeChange' => $this->change($incomeTotal, (int) $payments($before, $from)->sum('amount')),
            'gmv' => $gmvTotal,
            'gmvChange' => $this->change($gmvTotal, (int) $bookings($before, $from)->sum('price')),
            'bookings' => $bookingCount,
            'bookingsChange' => $this->change($bookingCount, $bookings($before, $from)->count()),
            'newShops' => $newShops,
            'newShopsChange' => $this->change($newShops, Shop::real()->where('created_at', '>=', $before)->where('created_at', '<', $from)->count()),
            'deposits' => (int) Booking::whereNotNull('deposit_paid_at')->whereHas('shop', fn ($q) => $q->where('currency', $currency)->where('is_demo', false))
                ->where('deposit_paid_at', '>=', $from)->where('deposit_paid_at', '<', $to)->sum('deposit_amount'),
            'otherCurrencyShops' => Shop::real()->where('currency', '!=', $currency)->count(),
            'incomeSeries' => $this->points($income, $currency, 'payment'),
            'gmvSeries' => $this->points($gmv, $currency, 'booking'),
            'signupSeries' => $this->points($signups, null, null),
            'topShops' => $this->ranked($topShops->mapWithKeys(fn ($total, $id) => [$names[$id] ?? 'Deleted shop' => (int) $total])->all(), $currency, limit: 8),
            'byType' => $this->ranked(
                Shop::real()->published()->toBase()->selectRaw('business_type, count(*) as total')->groupBy('business_type')->pluck('total', 'business_type')
                    ->mapWithKeys(fn ($total, $type) => [(\App\Models\BusinessType::names(true)[$type] ?? ucfirst((string) $type)) => (int) $total])->all(),
                null,
            ),
        ];
    }

    /* ------------------------------------------------------------------ helpers */

    /** Percentage change, or null when there's nothing to compare with. */
    public function change(int|float $now, int|float $before): ?int
    {
        return $before > 0 ? (int) round(($now - $before) / $before * 100) : null;
    }

    public function bucketKey(\DateTimeInterface $t, string $bucket): string
    {
        $t = CarbonImmutable::instance($t);

        return match ($bucket) {
            'week' => $t->startOfWeek()->format('Y-m-d'),
            'month' => $t->format('Y-m'),
            default => $t->format('Y-m-d'),
        };
    }

    /** Every day / week / month in the range, at zero, so gaps show as gaps. */
    public function emptyBuckets(CarbonImmutable $start, CarbonImmutable $end, string $bucket): array
    {
        $buckets = [];
        $cursor = match ($bucket) {
            'week' => $start->startOfWeek(),
            'month' => $start->startOfMonth(),
            default => $start->startOfDay(),
        };

        while ($cursor <= $end) {
            $buckets[$this->bucketKey($cursor, $bucket)] = [
                'label' => match ($bucket) {
                    'week' => 'Week of '.$cursor->format('j M'),
                    'month' => $cursor->format('F Y'),
                    default => $cursor->format('D j M'),
                },
                'short' => match ($bucket) {
                    'month' => $cursor->format('M'),
                    default => $cursor->format('j M'),
                },
                'value' => 0,
                'count' => 0,
            ];
            $cursor = match ($bucket) {
                'week' => $cursor->addWeek(),
                'month' => $cursor->addMonth(),
                default => $cursor->addDay(),
            };
        }

        return $buckets;
    }

    /** Buckets as chart points: money (with a count of $noun) or plain counts. */
    public function points(array $buckets, ?string $currency, ?string $noun): array
    {
        return array_values(array_map(fn ($b) => [
            'label' => $b['label'],
            'short' => $b['short'],
            'value' => $b['value'],
            'display' => $currency ? Money::format($b['value'], $currency) : number_format($b['value']),
            'detail' => $noun ? $b['count'].' '.str($noun)->plural($b['count']) : null,
        ], $buckets));
    }

    /** Largest first; the tail folds into "Other". */
    public function ranked(array $totals, ?string $currency, int $limit = 7): array
    {
        arsort($totals);
        $totals = array_filter($totals, fn ($v) => $v > 0);

        if (count($totals) > $limit + 1) {
            $rest = array_sum(array_slice($totals, $limit));
            $totals = array_slice($totals, 0, $limit, true) + ['Other' => $rest];
        }

        $sum = array_sum($totals) ?: 1;

        return collect($totals)->map(fn ($value, $name) => [
            'name' => (string) $name,
            'value' => $value,
            'display' => $currency ? Money::format($value, $currency) : number_format($value),
            'detail' => round($value / $sum * 100).'% of total',
        ])->values()->all();
    }
}
