<?php

namespace Database\Factories;

use App\Enums\PlantGroup;
use App\Models\SourcePlant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SourcePlant>
 */
class SourcePlantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city(),
            'plant_group' => PlantGroup::Toller,
        ];
    }
}
