<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => fake()->randomElement([1, 2, 3]),
            'status' => fake()->randomElement(['pending', 'paid', 'cancelled']),
            'total' => 0,
        ];
    }
}
