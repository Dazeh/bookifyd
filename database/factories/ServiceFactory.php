<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'name' => fake()->randomElement(['Haircut', 'Skin fade', 'Beard trim', 'Hot towel shave']),
            'duration_minutes' => 30,
            'buffer_minutes' => 0,
            'price' => 2000,
        ];
    }
}
