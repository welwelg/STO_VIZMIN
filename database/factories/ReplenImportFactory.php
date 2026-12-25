<?php

namespace Database\Factories;

use App\Models\ReplenImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReplenImport>
 */
class ReplenImportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_name' => fake()->name(),
            'file_name' => 'replen.xlsx',
            'path' => 'replens/'.fake()->uuid().'.xlsx',
        ];
    }
}
