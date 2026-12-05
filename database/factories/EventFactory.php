<?php

namespace Database\Factories;

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    public function definition(): array
    {
        $startsAt = fake()->dateTimeBetween('+1 day', '+6 months');

        return [
            'organizer_id' => User::factory()->organizer(),
            'venue_id' => Venue::factory(),
            'title' => fake()->randomElement(['Concert', 'Festival', 'Gala', 'Match', 'Conférence', 'Nuit']).' '.fake()->words(2, true),
            'description' => fake()->paragraph(),
            'category' => fake()->randomElement(EventCategory::cases()),
            'status' => EventStatus::Published,
            'starts_at' => $startsAt,
            'ends_at' => (clone $startsAt)->modify('+3 hours'),
        ];
    }

    public function published(): static
    {
        return $this->state(['status' => EventStatus::Published]);
    }

    public function draft(): static
    {
        return $this->state(['status' => EventStatus::Draft]);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => EventStatus::Cancelled]);
    }

    /** Événement à venir (entre demain et dans 6 mois). */
    public function upcoming(): static
    {
        return $this->state(function () {
            $startsAt = fake()->dateTimeBetween('+1 day', '+6 months');

            return ['starts_at' => $startsAt, 'ends_at' => (clone $startsAt)->modify('+3 hours')];
        });
    }

    /** Événement passé (dans les 6 derniers mois). */
    public function past(): static
    {
        return $this->state(function () {
            $startsAt = fake()->dateTimeBetween('-6 months', '-1 day');

            return ['starts_at' => $startsAt, 'ends_at' => (clone $startsAt)->modify('+3 hours')];
        });
    }
}
