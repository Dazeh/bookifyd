<?php

namespace Tests\Concerns;

use App\Models\Service;
use App\Models\Shop;
use App\Models\Staff;
use App\Models\User;
use App\Models\WorkingHour;
use Illuminate\Support\Carbon;

trait CreatesShop
{
    protected Shop $shop;
    protected User $owner;
    protected Staff $barber;
    protected Service $haircut;

    /**
     * Frozen clock: Tuesday 5 Jan 2027 08:00 London (GMT, so UTC = local).
     * Shop open every day 09:00–17:00; one barber; 30-minute haircut.
     */
    protected function createShop(array $attributes = []): Shop
    {
        Carbon::setTestNow(Carbon::parse('2027-01-05 08:00', 'Europe/London'));

        $this->owner = User::factory()->create();
        $this->shop = Shop::factory()->create(['owner_id' => $this->owner->id] + $attributes);

        foreach (range(0, 6) as $dow) {
            WorkingHour::create(['shop_id' => $this->shop->id, 'day_of_week' => $dow, 'starts_at' => '09:00', 'ends_at' => '17:00']);
        }

        $this->barber = Staff::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Jo']);
        $this->haircut = Service::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Haircut', 'duration_minutes' => 30, 'price' => 2000]);
        $this->haircut->staff()->attach($this->barber);

        return $this->shop;
    }
}
