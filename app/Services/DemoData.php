<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingExtra;
use App\Models\Customer;
use App\Models\Review;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Made-up clients, a year of bookings (and three weeks ahead) and reviews, so a demo shop's
 * calendar, clients, Insights and website look like a busy business's. Used for demo shops
 * (admin → shop → "Fill with demo data") and locally by `php artisan demo:insights`.
 *
 * Demo clients have @demo.test addresses: that's how they're found to remove, and nothing is
 * ever emailed to them (Customer::routeNotificationForMail).
 */
class DemoData
{
    public const DOMAIN = 'demo.test';

    private const FIRST = ['Amy', 'Ben', 'Chloe', 'Dan', 'Ella', 'Finn', 'Grace', 'Harry', 'Isla', 'Jack', 'Kate', 'Liam', 'Mia', 'Noah', 'Olivia', 'Pat', 'Ruby', 'Sam', 'Tom', 'Zoe', 'Aoife', 'Ciara', 'Conor', 'Niamh', 'Sean'];

    private const LAST = ['Byrne', 'Kelly', 'Murphy', 'Walsh', 'Smith', 'Brown', 'Taylor', 'Wilson', 'Doyle', 'Ryan', "O'Brien", 'Quinn', 'Hughes', 'Clarke', 'Reid'];

    private const PRAISE = [
        5 => ['Brilliant as always, thank you!', 'Best in town. Booking again already.', 'Really friendly and so easy to book.', 'Exactly what I asked for. Couldn\'t be happier.',
            'Great atmosphere and spot-on result.', 'Always on time and always great.', 'Lovely people and a fantastic job.', null, null],
        4 => ['Very good, a short wait but worth it.', 'Great job, will be back.', 'Really happy with it.', null],
        3 => ['Good, but running a bit late on the day.', 'Fine, nothing special.'],
    ];

    private const REPLIES = ['Thanks so much! See you next time.', 'Thank you, really appreciate it!', 'Thanks for the kind words!', 'Sorry about the wait, thanks for bearing with us!'];

    public static function isDemoEmail(?string $email): bool
    {
        return $email !== null && Str::endsWith(Str::lower($email), '@'.self::DOMAIN);
    }

    /** Whether the shop has a team member who does a service it offers: needed to make bookings. */
    public function canFill(Shop $shop): bool
    {
        return $this->bookableServices($shop)->isNotEmpty();
    }

    /** @return array{bookings:int, clients:int, reviews:int} */
    public function fill(Shop $shop): array
    {
        $shop->load(['openingHours', 'staff', 'services.staff']);

        return DB::transaction(function () use ($shop) {
            $this->clear($shop);
            [$bookings, $clients] = $this->seedBookings($shop);
            $reviews = $this->seedReviews($shop);
            \Illuminate\Support\Facades\Cache::forget("next-free-by-service:{$shop->id}");

            return ['bookings' => $bookings, 'clients' => $clients, 'reviews' => $reviews];
        });
    }

    public function clear(Shop $shop): void
    {
        $customers = Customer::where('shop_id', $shop->id)->where('email', 'like', '%@'.self::DOMAIN)->pluck('id');
        $bookings = Booking::where('shop_id', $shop->id)->where(fn ($q) => $q->whereIn('customer_id', $customers)->orWhere('source', 'demo'))->pluck('id');

        $bookings->chunk(500)->each(function ($chunk) {
            Review::whereIn('booking_id', $chunk)->delete();
            BookingExtra::whereIn('booking_id', $chunk)->delete();
            Booking::whereIn('id', $chunk)->delete();
        });
        $customers->chunk(500)->each(fn ($chunk) => Customer::whereIn('id', $chunk)->delete());
        \Illuminate\Support\Facades\Cache::forget("next-free-by-service:{$shop->id}");
    }

    public function hasDemoData(Shop $shop): bool
    {
        return Customer::where('shop_id', $shop->id)->where('email', 'like', '%@'.self::DOMAIN)->exists();
    }

    private function bookableServices(Shop $shop): Collection
    {
        return $shop->services->filter(fn ($s) => $s->is_active && ! $s->is_add_on_only && $s->staff->where('is_active', true)->isNotEmpty())->values();
    }

    /** @return array{int, int} bookings, clients */
    private function seedBookings(Shop $shop): array
    {
        $tz = $shop->timezone;
        $now = CarbonImmutable::now($tz);
        $services = $this->bookableServices($shop);
        if ($services->isEmpty()) {
            return [0, 0];
        }
        $extrasPool = $shop->services->filter(fn ($s) => $s->is_active && $s->price > 0)->sortBy('price')->take(4)->values();
        $hours = $shop->openingHours->groupBy('day_of_week');
        $interval = max(15, (int) $shop->slot_interval);

        // A steady base that grows through the year, busier on Fridays and Saturdays.
        $base = mt_rand(3, 6);
        $dayWeight = [0 => 0.5, 1 => 0.7, 2 => 0.8, 3 => 0.9, 4 => 1.1, 5 => 1.4, 6 => 1.6];

        $customers = collect();
        $count = 0;
        $taken = [];   // staff id => [[start, end], ...] per day, so nobody is double-booked

        for ($day = $now->subDays(364)->startOfDay(); $day <= $now->addDays(21); $day = $day->addDay()) {
            $ranges = $hours->get($day->dayOfWeek) ?? collect();
            if ($ranges->isEmpty()) {
                continue;
            }

            $future = $day->gt($now->startOfDay());
            $growth = 0.7 + 0.6 * ($now->subDays(364)->diffInDays($day) / 385);   // ~70% → ~130%
            $seasonal = in_array($day->month, [11, 12], true) ? 1.25 : ($day->month === 1 ? 0.8 : 1.0);
            // Further ahead is emptier, as in real life, so the demo website still has times to show.
            $ahead = $future ? max(0.2, 1 - $now->diffInDays($day) / 21) * 0.7 : 1;
            $wanted = max(0, (int) round($base * $dayWeight[$day->dayOfWeek] * $growth * $seasonal * $ahead + mt_rand(-1, 2)));
            $taken = [];

            for ($n = 0; $n < $wanted; $n++) {
                $service = $this->pick($services);
                $range = $ranges->random();
                [$open, $close] = [$this->minutes($range->starts_at), $this->minutes($range->ends_at)];
                $extras = $extrasPool->reject(fn ($e) => $e->id === $service->id)->values();
                $extra = $extras->isNotEmpty() && mt_rand(1, 100) <= 22 ? $extras->random() : null;
                $minutes = $service->duration_minutes + ($extra?->duration_minutes ?? 0);
                $latest = $close - $minutes;
                if ($latest <= $open) {
                    continue;
                }

                // Busier late morning and late afternoon.
                $at = (int) round($open + ($latest - $open) * (mt_rand(0, 1) ? mt_rand(15, 50) : mt_rand(55, 100)) / 100);
                $at = $open + intdiv($at - $open, $interval) * $interval;
                $staff = $service->staff->where('is_active', true)->random();
                $clash = collect($taken[$staff->id] ?? [])->contains(fn ($t) => $at < $t[1] && $at + $minutes > $t[0]);
                if ($clash) {
                    continue;
                }
                $start = $day->setTime(intdiv($at, 60), $at % 60);
                if ($future && $start->lt($now->addHours(2))) {
                    continue;
                }
                $taken[$staff->id][] = [$at, $at + $minutes];

                $past = $start < $now;
                $roll = mt_rand(1, 100);
                $status = ! $past ? ($roll <= 6 ? BookingStatus::Cancelled : BookingStatus::Confirmed)
                    : ($roll <= 7 ? BookingStatus::Cancelled : ($roll <= 10 ? BookingStatus::NoShow : BookingStatus::Completed));
                $source = mt_rand(1, 100);

                $customer = $this->customerFor($shop, $customers, $start);

                $booking = Booking::forceCreate([
                    'shop_id' => $shop->id,
                    'customer_id' => $customer->id,
                    'staff_id' => $staff->id,
                    'service_id' => $service->id,
                    'starts_at' => $start->utc(),
                    'ends_at' => $start->addMinutes($minutes)->utc(),
                    'buffer_minutes' => $service->buffer_minutes,
                    'status' => $status,
                    'source' => $source <= 78 ? 'online' : ($source <= 92 ? 'dashboard' : 'walk_in'),
                    'price' => $service->price + ($extra?->price ?? 0),
                    'cancelled_at' => $status === BookingStatus::Cancelled ? $start->subDays(mt_rand(0, 3))->utc() : null,
                    'cancelled_by' => $status === BookingStatus::Cancelled ? 'customer' : null,
                    // Never email demo clients (they can't receive it anyway).
                    'reminder_sent_at' => now(),
                    'review_requested_at' => now(),
                    'rebook_sent_at' => now(),
                    'text_reminder' => false,
                    'created_at' => $start->subDays(mt_rand(0, 14))->utc(),
                    'updated_at' => now(),
                ]);

                if ($extra) {
                    BookingExtra::create(['booking_id' => $booking->id, 'service_id' => $extra->id, 'name' => $extra->name, 'price' => $extra->price, 'duration_minutes' => $extra->duration_minutes]);
                }
                $count++;
            }
        }

        return [$count, $customers->count()];
    }

    /** About a third of the last nine months' visits get a review, mostly five stars. */
    private function seedReviews(Shop $shop): int
    {
        $count = 0;
        Booking::with('customer')->where('shop_id', $shop->id)->where('status', BookingStatus::Completed)
            ->where('starts_at', '>', now()->subMonths(9))
            ->whereHas('customer', fn ($q) => $q->where('email', 'like', '%@'.self::DOMAIN))
            ->orderBy('starts_at')
            ->each(function (Booking $booking) use ($shop, &$count) {
                if (mt_rand(1, 100) > 30) {
                    return;
                }
                $roll = mt_rand(1, 100);
                $rating = $roll <= 74 ? 5 : ($roll <= 95 ? 4 : 3);
                $comment = self::PRAISE[$rating][array_rand(self::PRAISE[$rating])];
                $at = CarbonImmutable::instance($booking->ends_at)->addHours(mt_rand(2, 60));
                $reply = $comment && mt_rand(1, 100) <= 30;

                Review::forceCreate([
                    'shop_id' => $shop->id,
                    'booking_id' => $booking->id,
                    'customer_id' => $booking->customer_id,
                    'staff_id' => $booking->staff_id,
                    'rating' => $rating,
                    'comment' => $comment,
                    'reviewer_name' => Review::displayName($booking->customer->name),
                    'reply' => $reply ? self::REPLIES[array_rand(self::REPLIES)] : null,
                    'replied_at' => $reply ? $at->addHours(mt_rand(1, 30)) : null,
                    'created_at' => $at,
                    'updated_at' => $at,
                ]);
                $count++;
            });

        return $count;
    }

    /** Mostly returning clients; a new one now and then (created on their first visit). */
    private function customerFor(Shop $shop, Collection $customers, CarbonImmutable $when): Customer
    {
        if ($customers->count() > 8 && mt_rand(1, 100) <= 72) {
            return $customers->random();
        }

        $first = self::FIRST[array_rand(self::FIRST)];
        $last = self::LAST[array_rand(self::LAST)];
        $customer = Customer::forceCreate([
            'shop_id' => $shop->id,
            'name' => "$first $last",
            'email' => Str::lower(Str::slug("$first $last", '.')).'.'.Str::lower(Str::random(5)).'@'.self::DOMAIN,
            'phone' => '07700 900'.str_pad((string) mt_rand(0, 999), 3, '0', STR_PAD_LEFT),   // Ofcom's range for drama: never a real number
            'created_at' => $when->utc(),
            'updated_at' => $when->utc(),
        ]);
        $customers->push($customer);

        return $customer;
    }

    /** Popular services first: earlier ones are picked more often. */
    private function pick(Collection $services)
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
