<?php

namespace App\Actions\Shipments;

use App\Enums\OverallStatusCode;
use App\Enums\PierStatusCode;
use App\Enums\WarehouseStatusCode;
use App\Models\OverallStatus;
use App\Models\PierStatus;
use App\Models\Shipment;
use App\Models\WarehouseStatus;

/**
 * The one place that decides the pier and overall status. They follow from the
 * dates and the warehouse status, so users never choose them.
 */
class SetShipmentStatus
{
    public function handle(Shipment $shipment): void
    {
        $pier = $this->pierStatus($shipment);

        $shipment->pier_status_id = $pier === null
            ? null
            : PierStatus::query()->where('code', $pier)->valueOrFail('id');
        $shipment->overall_status_id = OverallStatus::query()
            ->where('code', $this->overallStatus($shipment, $pier))
            ->valueOrFail('id');
    }

    private function pierStatus(Shipment $shipment): ?PierStatusCode
    {
        return match (true) {
            $shipment->delivered_date !== null => PierStatusCode::Delivered,
            $shipment->discharged_date !== null => PierStatusCode::Discharged,
            $shipment->ata_port !== null => PierStatusCode::AtDestinationPort,
            $shipment->atd !== null => PierStatusCode::InTransit,
            $shipment->date_dispatched !== null => PierStatusCode::AtPortOfOrigin,
            default => null,
        };
    }

    private function overallStatus(Shipment $shipment, ?PierStatusCode $pier): OverallStatusCode
    {
        return match ($pier) {
            PierStatusCode::Delivered => OverallStatusCode::Completed,
            PierStatusCode::Discharged => OverallStatusCode::Discharged,
            PierStatusCode::AtDestinationPort => OverallStatusCode::AtDestinationPort,
            PierStatusCode::InTransit => OverallStatusCode::InTransit,
            PierStatusCode::AtPortOfOrigin => OverallStatusCode::AtOriginPort,
            null => $this->isOnsite($shipment) ? OverallStatusCode::ForDispatch : OverallStatusCode::Booked,
        };
    }

    private function isOnsite(Shipment $shipment): bool
    {
        return WarehouseStatus::query()
            ->whereKey($shipment->warehouse_status_id)
            ->where('code', WarehouseStatusCode::Onsite)
            ->exists();
    }
}
