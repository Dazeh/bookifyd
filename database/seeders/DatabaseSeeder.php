<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\User;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Demo data. Log in as owner@example.com / password for the shop dashboard,
 * or customer@example.com / password as a client.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::factory()->create(['name' => 'Alex Morgan', 'email' => 'owner@example.com']);
        $client = User::factory()->create(['name' => 'Sam Taylor', 'email' => 'customer@example.com', 'phone' => '07700 900123']);
        User::factory()->create(['name' => 'Jordan Lee', 'email' => 'staff@example.com']);

        $shop = new Shop([
            'name' => 'Sharp Fade Barbers',
            'business_type' => 'barber',
            'description' => "Traditional barbering with a modern edge.\nWalk-ins welcome, but booking guarantees your chair.",
            'tagline' => 'Classic cuts, skin fades and hot towel shaves in the heart of Belfast.',
            'brand_color' => '#b45309',
            'instagram_url' => 'https://instagram.com/sharpfadebarbers',
            'phone' => '028 9000 0000',
            'email' => 'owner@example.com',
            'address_line1' => '12 High Street',
            'city' => 'Belfast',
            'postcode' => 'BT1 1AA',
            'is_published' => true,
            'min_notice_minutes' => 30,
        ]);
        $shop->owner_id = $owner->id;
        $shop->slug = 'sharp-fade-barbers';
        $shop->save();

        // Tue–Fri 9–6 (Thu late until 8), Sat 9–4.
        foreach ([2 => ['09:00', '18:00'], 3 => ['09:00', '18:00'], 4 => ['09:00', '20:00'], 5 => ['09:00', '18:00'], 6 => ['09:00', '16:00']] as $dow => [$open, $close]) {
            WorkingHour::create(['shop_id' => $shop->id, 'day_of_week' => $dow, 'starts_at' => $open, 'ends_at' => $close]);
        }

        $alex = $shop->staff()->create(['name' => 'Alex Morgan', 'email' => $owner->email, 'user_id' => $owner->id, 'role' => 'manager', 'title' => 'Owner & Master Barber', 'color' => '#6366f1']);
        $jordan = $shop->staff()->create(['name' => 'Jordan Lee', 'email' => 'staff@example.com', 'user_id' => User::where('email', 'staff@example.com')->value('id'), 'title' => 'Senior Barber', 'color' => '#ec4899', 'sort_order' => 1]);
        $casey = $shop->staff()->create(['name' => 'Casey Byrne', 'title' => 'Barber', 'color' => '#10b981', 'sort_order' => 2]);

        // Casey works Wed–Sat with a lunch break.
        foreach ([3, 4, 5, 6] as $dow) {
            WorkingHour::create(['shop_id' => $shop->id, 'staff_id' => $casey->id, 'day_of_week' => $dow, 'starts_at' => '10:00', 'ends_at' => '13:00']);
            WorkingHour::create(['shop_id' => $shop->id, 'staff_id' => $casey->id, 'day_of_week' => $dow, 'starts_at' => '13:30', 'ends_at' => '17:00']);
        }

        $menu = [
            'Haircuts' => [['Haircut', 30, 1800], ['Skin fade', 45, 2200], ['Scissor cut', 45, 2400], ['Buzz cut', 20, 1200], ['Kids cut (under 12)', 30, 1400]],
            'Beard' => [['Beard trim', 20, 1200], ['Hot towel shave', 30, 2000]],
            'Packages' => [['Haircut & beard trim', 50, 2800], ['The Works (cut, beard, hot towel)', 75, 4000]],
        ];

        $services = collect();
        $sort = 0;
        foreach ($menu as $categoryName => $items) {
            $category = $shop->serviceCategories()->create(['name' => $categoryName, 'sort_order' => $sort++]);
            foreach ($items as $i => [$name, $duration, $price]) {
                $service = $shop->services()->create([
                    'service_category_id' => $category->id,
                    'name' => $name,
                    'duration_minutes' => $duration,
                    'buffer_minutes' => $duration >= 45 ? 5 : 0,
                    'price' => $price,
                    'sort_order' => $i,
                ]);
                $service->staff()->sync($name === 'Hot towel shave' ? [$alex->id] : [$alex->id, $jordan->id, $casey->id]);
                $services->push($service);
            }
        }

        $customers = collect([
            ['Sam Taylor', 'customer@example.com', '07700 900123', $client->id, 'No. 2 on the sides, scissors on top.'],
            ['Chris Walsh', 'chris@example.com', '07700 900456', null, null],
            ['Pat Kelly', 'pat@example.com', '07700 900789', null, 'Prefers Jordan.'],
            ['Robin Shaw', 'robin@example.com', '07700 900321', null, null],
            ['Jamie Quinn', null, '07700 900654', null, null],
        ])->map(function ($c) use ($shop) {
            $customer = new Customer(['name' => $c[0], 'email' => $c[1], 'phone' => $c[2], 'user_id' => $c[3], 'notes' => $c[4]]);
            $customer->shop_id = $shop->id;
            $customer->save();

            return $customer;
        });

        // Sprinkle bookings over the past fortnight and the next week, within opening hours.
        $tz = $shop->timezone;
        $staff = [$alex, $jordan, $casey];
        $today = CarbonImmutable::now($tz)->startOfDay();

        for ($offset = -14; $offset <= 7; $offset++) {
            $day = $today->addDays($offset);
            if (! in_array($day->dayOfWeek, [3, 4, 5, 6], true)) {
                continue;
            }

            foreach ($staff as $s => $member) {
                foreach (['10:00', '11:00', '14:00', '15:30'] as $k => $time) {
                    if (($offset + $s + $k) % 3 === 0) {
                        continue; // leave gaps
                    }

                    $service = $services[($offset + 100 + $s * 3 + $k) % $services->count()];
                    if (! $service->staff->contains($member)) {
                        continue;
                    }

                    $start = $day->setTimeFromTimeString($time)->utc();
                    $past = $start->isPast();

                    Booking::create([
                        'shop_id' => $shop->id,
                        'customer_id' => $customers[($offset + 100 + $s + $k) % $customers->count()]->id,
                        'staff_id' => $member->id,
                        'service_id' => $service->id,
                        'starts_at' => $start,
                        'ends_at' => $start->addMinutes($service->duration_minutes),
                        'buffer_minutes' => $service->buffer_minutes,
                        'status' => $past ? (($offset + $k) % 11 === 0 ? BookingStatus::NoShow : BookingStatus::Completed) : BookingStatus::Confirmed,
                        'source' => $k % 2 ? 'online' : 'dashboard',
                        'price' => $service->price,
                    ]);
                }
            }
        }

        // A couple of other published shops for the marketplace.
        Shop::factory()->count(3)->sequence(
            ['name' => 'The Gentlemen\'s Cut', 'slug' => 'the-gentlemens-cut', 'city' => 'Derry'],
            ['name' => 'Blush Hair Studio', 'slug' => 'blush-hair-studio', 'city' => 'Lisburn', 'business_type' => 'hair_salon'],
            ['name' => 'Northside Barbers', 'slug' => 'northside-barbers', 'city' => 'Belfast'],
        )->create();
    }
}
