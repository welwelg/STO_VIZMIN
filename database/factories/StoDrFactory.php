<?php

namespace Database\Factories;

use App\Models\Sto;
use App\Models\StoDr;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoDr>
 */
class StoDrFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sto_id' => Sto::factory(),
            'dr_number' => fake()->unique()->numerify('80########'),
        ];
    }
}
