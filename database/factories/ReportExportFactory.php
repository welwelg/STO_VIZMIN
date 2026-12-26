<?php

namespace Database\Factories;

use App\Enums\ExportStatus;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportExport>
 */
class ReportExportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'file_name' => 'monitoring.xlsx',
            'path' => 'exports/'.fake()->uuid().'.xlsx',
            'filters' => [
                'search' => '', 'month' => now()->format('Y-m'), 'tab' => '', 'plant' => '', 'destination' => '', 'line' => '',
                'pier' => '', 'show' => '', 'sort' => '', 'direction' => 'asc',
            ],
            'total_rows' => 1,
            'status' => ExportStatus::Queued,
        ];
    }
}
