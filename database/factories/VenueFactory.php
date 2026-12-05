<?php

namespace Database\Factories;

use App\Models\Venue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Venue>
 */
class VenueFactory extends Factory
{
    /** Villes utilisées par les factories et les seeders. */
    public const CITIES = [
        'Abidjan', 'Bouaké', 'Yamoussoukro', 'San-Pédro', 'Korhogo', 'Daloa',
        'Dakar', 'Lomé', 'Cotonou', 'Ouagadougou', 'Bamako', 'Accra',
    ];

    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['Palais', 'Stade', 'Espace', 'Salle', 'Centre']).' '.fake()->lastName(),
            'city' => fake()->randomElement(self::CITIES),
            'address' => fake()->streetAddress(),
            'capacity' => fake()->randomElement([300, 800, 1500, 5000, 20000]),
        ];
    }
}
