<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'customer_name' => fake()->name(),
            'customer_email' => fake()->safeEmail(),
            'customer_phone' => fake()->phoneNumber(),
            'shipping_address' => fake()->address(),
            'payment_method' => 'card',
            'payment_status' => Order::PAYMENT_PENDING,
            'status' => Order::STATUS_PENDING,
            'subtotal' => 50.00,
            'shipping' => 0,
            'total' => 50.00,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn () => ['payment_status' => Order::PAYMENT_PAID]);
    }
}
