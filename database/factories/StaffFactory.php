<?php

namespace Database\Factories;

use App\Models\Shop;
use App\Models\Staff;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Staff>
 */
class StaffFactory extends Factory
{
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'name' => fake()->firstName(),
            'title' => 'Barber',
            'color' => fake()->randomElement(['#6366f1', '#ec4899', '#f59e0b', '#10b981']),
        ];
    }
}
