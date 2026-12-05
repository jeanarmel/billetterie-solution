<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory()->paid(),
            'ticket_category_id' => TicketCategory::factory(),
            'code' => (string) Str::uuid(),
            'holder_name' => fake()->name(),
            'scanned_at' => null,
        ];
    }

    public function scanned(): static
    {
        return $this->state(fn () => ['scanned_at' => now()]);
    }
}
