<?php

namespace App\Actions\Shipments;

use App\Models\MonitoringPeriod;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class ListShipmentFields
{
    /**
     * Every field this user may see, with its value for the form and the text to
     * show.
     *
     * @return array<string, array{value: string, text: string|null}>
     */
    public function handle(Shipment $shipment, User $user): array
    {
        $month = (string) $shipment->period?->month;
        $fields = [
            'month' => ['value' => $month, 'text' => MonitoringPeriod::label($month)],
            'shipping_line_id' => ['value' => (string) $shipment->shipping_line_id, 'text' => $shipment->shippingLine?->name],
            'trucker_id' => ['value' => (string) $shipment->trucker_id, 'text' => $shipment->trucker?->name],
            'shipment_mode_id' => ['value' => (string) $shipment->shipment_mode_id, 'text' => $shipment->shipmentMode?->name],
            'warehouse_status_id' => ['value' => (string) $shipment->warehouse_status_id, 'text' => $shipment->warehouseStatus?->name],
        ];

        foreach (['cv_ref', 'first_leg_sd_ref', 'sd_ref', 'booking_no', 'vessel', 'plate_number', 'remarks', 'dispatch_remarks', 'notes'] as $field) {
            $value = $shipment->getAttribute($field);
            $fields[$field] = ['value' => (string) $value, 'text' => $value];
        }

        foreach (['call_time_from', 'call_time_to'] as $field) {
            $value = $shipment->getAttribute($field);
            $time = $value === null ? null : Carbon::parse($value);
            $fields[$field] = ['value' => (string) $time?->format('H:i'), 'text' => $time?->format('g:i A')];
        }

        foreach ([
            'booking_date', 'dispatch_schedule', 'date_dispatched', 'etd', 'eta_port', 'latest_etd', 'latest_eta_port',
            'atd', 'ata_port', 'discharged_date', 'delivered_date',
        ] as $field) {
            $date = $shipment->getAttribute($field);
            $fields[$field] = ['value' => (string) $date?->format('Y-m-d'), 'text' => $date?->format('M j, Y')];
        }

        return Arr::except($fields, Shipment::hiddenFields($user));
    }
}
