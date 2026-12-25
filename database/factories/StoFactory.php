<?php

namespace Database\Factories;

use App\Models\Destination;
use App\Models\SourcePlant;
use App\Models\Sto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sto>
 */
class StoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sto_number' => fake()->unique()->numerify('45########'),
            'source_plant_id' => SourcePlant::factory(),
            'destination_id' => Destination::factory(),
        ];
    }
}
