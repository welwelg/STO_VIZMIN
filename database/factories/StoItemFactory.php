<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\StoDr;
use App\Models\StoItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoItem>
 */
class StoItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sto_dr_id' => StoDr::factory(),
            'line_number' => 1,
            'product_id' => Product::factory(),
            'quantity' => fake()->numberBetween(1, 1000),
        ];
    }
}
