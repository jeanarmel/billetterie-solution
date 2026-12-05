<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\TicketCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TicketCategory>
 */
class TicketCategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'name' => fake()->randomElement(['Standard', 'VIP', 'Tribune', 'Pelouse', 'Carré Or']),
            'price' => fake()->randomElement([2000, 5000, 10000, 15000, 25000, 50000]),
            'currency' => 'XOF',
            'quota' => fake()->numberBetween(50, 500),
        ];
    }

    /** Fixe le quota (par exemple 1 place, pour tester la survente). */
    public function quota(int $quota): static
    {
        return $this->state(['quota' => $quota]);
    }
}
