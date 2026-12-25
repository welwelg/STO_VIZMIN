<?php

namespace Database\Factories;

use App\Enums\SapImportStatus;
use App\Models\SapImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SapImport>
 */
class SapImportFactory extends Factory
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
            'file_name' => 'sap.xlsx',
            'path' => 'sap/'.fake()->uuid().'.xlsx',
            'file_hash' => hash('sha256', fake()->unique()->uuid()),
            'status' => SapImportStatus::Queued,
        ];
    }
}
