<?php

namespace Database\Factories;

use App\Models\OverallStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OverallStatus>
 */
class OverallStatusFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'sort_order' => fake()->unique()->numberBetween(100, 9999),
        ];
    }
}
