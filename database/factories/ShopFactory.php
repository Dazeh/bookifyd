<?php

namespace Database\Factories;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Shop>
 */
class ShopFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->lastName().' Barbers';

        return [
            'owner_id' => User::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'business_type' => 'barber',
            'city' => fake()->city(),
            'timezone' => 'Europe/London',
            'currency' => 'gbp',
            'is_published' => true,
            'slot_interval' => 15,
            'min_notice_minutes' => 0,
            'max_advance_days' => 60,
            'cancellation_notice_hours' => 24,
        ];
    }
}
