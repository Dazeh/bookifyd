<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Shop;
use App\Models\SubscriptionPayment;
use App\Support\Money;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV downloads for the Insights pages: a summary of what's on screen, and the
 * underlying records (a shop's bookings, the platform's subscription payments).
 * Amounts are plain decimals (12.50) so spreadsheets treat them as numbers.
 */
class InsightsExport
{
    /** Headline figures and chart data from InsightsService::forShop(). */
    public function shopSummary(Shop $shop, array $i): array
    {
        $vs = $i['period']['compare'];
        $rows = $this->periodRows($i);

        $rows[] = ['Totals', 'Earned', Money::toMajor($i['revenue']), $this->change($i['revenueChange'], $vs)];
        $rows[] = ['Totals', 'Bookings', $i['bookings'], $this->change($i['bookingsChange'], $vs)];
        $rows[] = ['Totals', 'Average booking', Money::toMajor($i['average']), $this->change($i['averageChange'], $vs)];
        $rows[] = ['Totals', 'Add-on sales', Money::toMajor($i['addOnRevenue']), $i['addOnUptake'].'% of bookings included an extra'];
        $rows[] = ['Totals', 'New clients', $i['newClients'], $this->change($i['newClientsChange'], $vs)];
        $rows[] = ['Totals', 'Cancelled or no-show', $i['lostCount'], $i['lostRate'].'% of bookings, '.Money::toMajor($i['lostValue']).' not earned'];
        $rows[] = ['Totals', 'Booked ahead', Money::toMajor($i['aheadValue']), $i['aheadCount'].' upcoming appointments'];

        array_push($rows, ...$this->seriesRows('Earnings by '.$i['period']['bucket'], $i['series'], money: true));
        array_push($rows, ...$this->rankedRows('Earnings by service', $i['byService'], money: true));
        array_push($rows, ...$this->rankedRows('Earnings by team member', $i['byStaff'], money: true));

        foreach ($i['heatmap']['rows'] as $day => $counts) {
            foreach ($i['heatmap']['hours'] as $n => $hour) {
                if ($counts[$n]) {
                    $rows[] = ['Busiest times', sprintf('%s %02d:00', $day, $hour), $counts[$n], 'bookings'];
                }
            }
        }

        return $this->withHeader($rows, $shop->currency);
    }

    /** Every booking in the period, whatever its status, in the shop's own time. */
    public function shopBookings(Shop $shop, array $period): \Generator
    {
        yield ['Reference', 'Date', 'Time', 'Status', 'Customer', 'Email', 'Phone', 'Service', 'Extras', 'Team member',
            'Price ('.strtoupper($shop->currency).')', 'Extras total', 'Deposit paid', 'Source'];

        $bookings = Booking::where('shop_id', $shop->id)
            ->where('starts_at', '>=', $period['start']->utc())->where('starts_at', '<', $period['end']->utc())
            ->with(['customer:id,name,email,phone', 'service:id,name', 'staff:id,name', 'extras:id,booking_id,name,price'])
            ->orderBy('starts_at');

        foreach ($bookings->lazy(500) as $b) {
            $local = $b->starts_at->setTimezone($shop->timezone);
            yield [
                $b->reference,
                $local->format('Y-m-d'),
                $local->format('H:i'),
                $b->status->label(),
                $b->customer?->name,
                $b->customer?->email,
                $b->customer?->phone,
                $b->service?->name ?? 'Removed service',
                $b->extras->pluck('name')->implode(', '),
                $b->staff?->name ?? 'Former team member',
                Money::toMajor($b->price),
                Money::toMajor((int) $b->extras->sum('price')),
                $b->deposit_paid_at ? Money::toMajor($b->deposit_amount) : '0.00',
                str($b->source)->replace('_', ' ')->ucfirst(),
            ];
        }
    }

    /** Headline figures and chart data from InsightsService::forPlatform(). */
    public function platformSummary(array $i): array
    {
        $vs = $i['period']['compare'];
        $bucket = $i['period']['bucket'];
        $rows = $this->periodRows($i);

        $rows[] = ['Totals', 'Subscription income', Money::toMajor($i['income']), $this->change($i['incomeChange'], $vs)];
        $rows[] = ['Totals', 'Monthly recurring revenue', $i['mrr'] !== null ? Money::toMajor($i['mrr']) : '', 'paying shops today'];
        $rows[] = ['Totals', 'New shops', $i['newShops'], $this->change($i['newShopsChange'], $vs)];
        $rows[] = ['Totals', 'Booked through shops', Money::toMajor($i['gmv']), $this->change($i['gmvChange'], $vs)];
        $rows[] = ['Totals', 'Bookings', $i['bookings'], $this->change($i['bookingsChange'], $vs)];
        $rows[] = ['Totals', 'Deposits taken', Money::toMajor($i['deposits']), 'paid online to shops'];

        array_push($rows, ...$this->seriesRows('Subscription income by '.$bucket, $i['incomeSeries'], money: true));
        array_push($rows, ...$this->seriesRows('Booked through shops by '.$bucket, $i['gmvSeries'], money: true));
        array_push($rows, ...$this->seriesRows('New shops by '.$bucket, $i['signupSeries'], money: false));
        array_push($rows, ...$this->rankedRows('Top shops by booking value', $i['topShops'], money: true));
        array_push($rows, ...$this->rankedRows('Published shops by type', $i['byType'], money: false));

        return $this->withHeader($rows, $i['currency']);
    }

    /** Paid subscription invoices in the period (all currencies). */
    public function platformPayments(array $period): \Generator
    {
        yield ['Paid at', 'Shop', 'Amount', 'Currency', 'Stripe invoice'];

        $payments = SubscriptionPayment::with('shop:id,name')
            ->where('paid_at', '>=', $period['start']->utc())->where('paid_at', '<', $period['end']->utc())
            ->orderBy('paid_at');

        foreach ($payments->lazy(500) as $p) {
            yield [
                $p->paid_at->setTimezone('Europe/London')->format('Y-m-d H:i'),
                $p->shop?->name ?? 'Deleted shop',
                Money::toMajor($p->amount),
                strtoupper($p->currency),
                $p->stripe_invoice_id,
            ];
        }
    }

    /** Stream rows as a CSV file Excel opens cleanly (UTF-8 BOM, no formula injection). */
    public function download(string $filename, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, array_map($this->cell(...), $row), escape: '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Text that a spreadsheet would run as a formula gets a leading apostrophe. */
    private function cell(mixed $value): string|int|float
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        $value = (string) $value;

        return $value !== '' && ! is_numeric($value) && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            ? "'".$value
            : $value;
    }

    private function periodRows(array $i): array
    {
        return [
            ['Period', 'From', $i['period']['start']->toDateString(), ''],
            ['Period', 'To', $i['period']['end']->toDateString(), ''],
            ['Period', 'Grouped by', $i['period']['bucket'], ''],
        ];
    }

    private function seriesRows(string $section, array $points, bool $money): array
    {
        return array_map(fn ($p) => [$section, $p['label'], $money ? Money::toMajor($p['value']) : $p['value'], $p['detail'] ?? ''], $points);
    }

    private function rankedRows(string $section, array $rows, bool $money): array
    {
        return array_map(fn ($r) => [$section, $r['name'], $money ? Money::toMajor($r['value']) : $r['value'], $r['detail']], $rows);
    }

    private function change(?int $change, string $vs): string
    {
        return match (true) {
            $change === null => '',
            $change === 0 => 'No change '.$vs,
            default => ($change > 0 ? 'Up ' : 'Down ').abs($change).'% '.$vs,
        };
    }

    private function withHeader(array $rows, string $currency): array
    {
        return [['Section', 'Item', 'Value ('.strtoupper($currency).' for amounts)', 'Note'], ...$rows];
    }
}
