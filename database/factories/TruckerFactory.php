<?php

namespace Database\Factories;

use App\Models\Trucker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Trucker>
 */
class TruckerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
        ];
    }
}
