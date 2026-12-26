<?php

namespace Database\Factories;

use App\Models\ShipmentMode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShipmentMode>
 */
class ShipmentModeFactory extends Factory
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
        ];
    }
}
