<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingExtra;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\SubscriptionPayment;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo data for the Insights pages: a year of bookings per shop and platform
 * subscription payments. Everything it creates is marked so --remove can take it out:
 * bookings with source "demo", customers at @demo.test, invoices "in_demo_…".
 */
class DemoInsights extends Command
{
    protected $signature = 'demo:insights {shop?* : Shop slugs (default: every shop with a team and services)} {--remove : Delete all demo data instead}';

    protected $description = 'Fill the Insights pages with a year of demo bookings and payments (local only)';

    private const FIRST = ['Amy', 'Ben', 'Chloe', 'Dan', 'Ella', 'Finn', 'Grace', 'Harry', 'Isla', 'Jack', 'Kate', 'Liam', 'Mia', 'Noah', 'Olivia', 'Pat', 'Ruby', 'Sam', 'Tom', 'Zoe', 'Aoife', 'Ciara', 'Conor', 'Niamh', 'Sean'];

    private const LAST = ['Byrne', 'Kelly', 'Murphy', 'Walsh', 'Smith', 'Brown', 'Taylor', 'Wilson', 'Doyle', 'Ryan', "O'Brien", 'Quinn', 'Hughes', 'Clarke', 'Reid'];

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Demo data is for local use only.');

            return self::FAILURE;
        }

        $this->remove();
        if ($this->option('remove')) {
            $this->info('Demo data removed.');

            return self::SUCCESS;
        }

        $shops = Shop::with(['openingHours', 'staff', 'services.staff'])
            ->when($this->argument('shop'), fn ($q, $slugs) => $q->whereIn('slug', $slugs))
            ->get()
            ->filter(fn (Shop $shop) => $shop->staff->isNotEmpty() && $shop->services->contains(fn ($s) => $s->is_active && ! $s->is_add_on_only && $s->staff->isNotEmpty()));

        if ($shops->isEmpty()) {
            $this->warn('No shops with both team members and services to fill.');

            return self::FAILURE;
        }

        foreach ($shops as $shop) {
            $count = DB::transaction(fn () => $this->seedShop($shop));
            $this->line("  {$shop->name}: $count bookings");
        }

        $payments = $this->seedPayments($shops);
        $this->info("Done. Added $payments demo subscription payments. Remove it all with: php artisan demo:insights --remove");

        return self::SUCCESS;
    }

    private function remove(): void
    {
        $ids = Booking::where('source', 'demo')->pluck('id');
        $ids->chunk(500)->each(function ($chunk) {
            BookingExtra::whereIn('booking_id', $chunk)->delete();
            Booking::whereIn('id', $chunk)->delete();
        });
        Customer::where('email', 'like', '%@demo.test')->delete();
        SubscriptionPayment::where('stripe_invoice_id', 'like', 'in_demo_%')->delete();
    }

    private function seedShop(Shop $shop): int
    {
        $tz = $shop->timezone;
        $now = CarbonImmutable::now($tz);
        $services = $shop->services->filter(fn ($s) => $s->is_active && ! $s->is_add_on_only && $s->staff->isNotEmpty())->values();
        $extrasPool = $shop->services->filter(fn ($s) => $s->is_active && $s->price > 0)->sortBy('price')->take(4)->values();
        $hours = $shop->openingHours->groupBy('day_of_week');
        $interval = max(15, (int) $shop->slot_interval);

        // A steady base that grows through the year, busier on Fridays and Saturdays.
        $base = mt_rand(3, 6);
        $dayWeight = [0 => 0.5, 1 => 0.7, 2 => 0.8, 3 => 0.9, 4 => 1.1, 5 => 1.4, 6 => 1.6];

        $customers = collect();
        $count = 0;

        for ($day = $now->subDays(364)->startOfDay(); $day <= $now->addDays(21); $day = $day->addDay()) {
            $ranges = $hours->get($day->dayOfWeek) ?? ($day->dayOfWeek === 0 ? collect() : collect([(object) ['starts_at' => '09:00', 'ends_at' => '17:30']]));
            if ($ranges->isEmpty()) {
                continue;
            }

            $growth = 0.7 + 0.6 * ($now->subDays(364)->diffInDays($day) / 385);   // ~70% → ~130%
            $seasonal = in_array($day->month, [11, 12], true) ? 1.25 : ($day->month === 1 ? 0.8 : 1.0);
            $wanted = (int) round($base * $dayWeight[$day->dayOfWeek] * $growth * $seasonal + mt_rand(-1, 2));

            for ($n = 0; $n < $wanted; $n++) {
                $service = $this->pick($services);
                $range = $ranges->random();
                [$open, $close] = [$this->minutes($range->starts_at), $this->minutes($range->ends_at)];
                $latest = $close - $service->duration_minutes;
                if ($latest <= $open) {
                    continue;
                }

                // Busier late morning and late afternoon.
                $at = (int) round($open + ($latest - $open) * (mt_rand(0, 1) ? mt_rand(15, 50) : mt_rand(55, 100)) / 100);
                $at = $open + intdiv($at - $open, $interval) * $interval;
                $start = $day->setTime(intdiv($at, 60), $at % 60);

                $extras = $extrasPool->reject(fn ($e) => $e->id === $service->id)->values();
                $extra = $extras->isNotEmpty() && mt_rand(1, 100) <= 22 ? $extras->random() : null;
                $minutes = $service->duration_minutes + ($extra?->duration_minutes ?? 0);

                $past = $start < $now;
                $roll = mt_rand(1, 100);
                $status = ! $past ? ($roll <= 6 ? BookingStatus::Cancelled : BookingStatus::Confirmed)
                    : ($roll <= 7 ? BookingStatus::Cancelled : ($roll <= 10 ? BookingStatus::NoShow : BookingStatus::Completed));

                $customer = $this->customerFor($shop, $customers, $start);

                $booking = Booking::forceCreate([
                    'shop_id' => $shop->id,
                    'customer_id' => $customer->id,
                    'staff_id' => $service->staff->random()->id,
                    'service_id' => $service->id,
                    'starts_at' => $start->utc(),
                    'ends_at' => $start->addMinutes($minutes)->utc(),
                    'buffer_minutes' => $service->buffer_minutes,
                    'status' => $status,
                    'source' => 'demo',
                    'price' => $service->price + ($extra?->price ?? 0),
                    'cancelled_at' => $status === BookingStatus::Cancelled ? $start->subDays(mt_rand(0, 3))->utc() : null,
                    'cancelled_by' => $status === BookingStatus::Cancelled ? 'customer' : null,
                    'reminder_sent_at' => now(),   // never email demo clients
                    'created_at' => $start->subDays(mt_rand(0, 14))->utc(),
                    'updated_at' => now(),
                ]);

                if ($extra) {
                    BookingExtra::create(['booking_id' => $booking->id, 'service_id' => $extra->id, 'name' => $extra->name, 'price' => $extra->price, 'duration_minutes' => $extra->duration_minutes]);
                }
                $count++;
            }
        }

        return $count;
    }

    /** Mostly returning clients; a new one now and then (created on their first visit). */
    private function customerFor(Shop $shop, $customers, CarbonImmutable $when): Customer
    {
        if ($customers->count() > 8 && mt_rand(1, 100) <= 72) {
            return $customers->random();
        }

        $first = self::FIRST[array_rand(self::FIRST)];
        $last = self::LAST[array_rand(self::LAST)];
        $customer = Customer::forceCreate([
            'shop_id' => $shop->id,
            'name' => "$first $last",
            'email' => Str::lower(Str::slug("$first $last", '.')).'.'.Str::lower(Str::random(5)).'@demo.test',
            'created_at' => $when->utc(),
            'updated_at' => $when->utc(),
        ]);
        $customers->push($customer);

        return $customer;
    }

    /** Monthly subscription payments: each shop joined at some point in the last year. */
    private function seedPayments($shops): int
    {
        $count = 0;
        foreach (Shop::all() as $shop) {
            $joined = CarbonImmutable::now()->subMonths(mt_rand(1, 11))->startOfMonth()->addDays(mt_rand(0, 27));
            $extra = $shops->contains('id', $shop->id) ? max(0, $shop->staff()->count() - 1) : 0;
            for ($paid = $joined->addDays(14); $paid <= now(); $paid = $paid->addMonth()) {   // after a 14-day trial
                SubscriptionPayment::create([
                    'shop_id' => $shop->id,
                    'stripe_invoice_id' => 'in_demo_'.Str::random(14),
                    'amount' => 2900 + $extra * 1000,
                    'currency' => 'gbp',
                    'paid_at' => $paid,
                ]);
                $count++;
            }
        }

        return $count;
    }

    /** Popular services first: earlier ones are picked more often. */
    private function pick($services)
    {
        $weights = $services->keys()->map(fn ($i) => max(1, 10 - $i * 2))->all();
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $i => $w) {
            if (($roll -= $w) <= 0) {
                return $services[$i];
            }
        }

        return $services->first();
    }

    private function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h * 60 + $m;
    }
}
