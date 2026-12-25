<?php

namespace Database\Factories;

use App\Enums\OverallStatusCode;
use App\Enums\WarehouseStatusCode;
use App\Models\Branch;
use App\Models\MonitoringPeriod;
use App\Models\OverallStatus;
use App\Models\Shipment;
use App\Models\WarehouseStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Needs the built-in statuses of MasterDataSeeder.
 *
 * @extends Factory<Shipment>
 */
class ShipmentFactory extends Factory
{
    /**
     * Define the model's default state: a newly booked trip of this month.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'monitoring_period_id' => fn () => MonitoringPeriod::forMonth(now()->format('Y-m'))->id,
            'branch_id' => Branch::factory(),
            'warehouse_status_id' => fn () => WarehouseStatus::query()->where('code', WarehouseStatusCode::NewlyBooked)->value('id'),
            'overall_status_id' => fn () => OverallStatus::query()->where('code', OverallStatusCode::Booked)->value('id'),
        ];
    }
}
