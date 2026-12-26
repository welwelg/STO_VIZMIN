<?php

namespace App\Actions\Shipments;

use App\Models\MonitoringPeriod;
use App\Models\ShipmentMode;
use App\Models\ShippingLine;
use App\Models\Trucker;
use App\Models\WarehouseStatus;

class ListShipmentChoices
{
    /**
     * The options of every select field of a trip. A trip can move to any open
     * month in use, or to the next one.
     *
     * @return array<string, list<array{value: string, label: string, active: bool}>>
     */
    public function handle(): array
    {
        return [
            'month' => array_map(
                fn (array $month): array => [...$month, 'active' => true],
                MonitoringPeriod::openOptions([now()->startOfMonth()->addMonth()->format('Y-m')]),
            ),
            'shipping_line_id' => ShippingLine::choices(ShippingLine::query()),
            'trucker_id' => Trucker::choices(Trucker::query()),
            'warehouse_status_id' => WarehouseStatus::choices(WarehouseStatus::query()->orderBy('sort_order')),
            'shipment_mode_id' => ShipmentMode::choices(ShipmentMode::query()),
        ];
    }
}
