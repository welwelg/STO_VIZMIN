<?php

namespace App\Actions\Sap;

use App\Actions\Shipments\RecordShipmentEvent;
use App\Actions\Shipments\UpdateShipment;
use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Writes the CV Ref. and the SD Ref. of the first leg on the trip of a SAP row,
 * with the same rules as the container page. The SD Ref. of the second leg is
 * entered by hand, so it is never changed here. The caller holds the trip.
 */
class SaveSapValues
{
    public function __construct(
        private UpdateShipment $updateShipment,
        private RecordShipmentEvent $recordEvent,
    ) {}

    /**
     * SAP wins over a different saved value. A value that SAP leaves blank stays.
     *
     * @throws ValidationException
     */
    public function handle(SapImport $sapImport, SapImportRow $row, Shipment $shipment, User $user): void
    {
        $values = $row->new_values;
        $shipment = $shipment->refresh();
        $saved = $shipment->only(['cv_ref', 'first_leg_sd_ref']);
        $attributes = [];

        if ($shipment->cv_ref_clean !== Shipment::cleanCvRef($values['cv_ref'])) {
            $attributes['cv_ref'] = $values['cv_ref'];
        }

        if ($values['sd_ref'] !== null && Str::upper((string) $shipment->first_leg_sd_ref) !== Str::upper($values['sd_ref'])) {
            $attributes['first_leg_sd_ref'] = $values['sd_ref'];
        }

        if ($attributes !== []) {
            $this->updateShipment->handle($shipment, $shipment->version, $attributes, null, $user);
        }

        $this->recordEvents($sapImport, $shipment, array_filter([
            isset($attributes['cv_ref']) ? $this->describe('CV Ref.', $saved['cv_ref'], $attributes['cv_ref']) : null,
            isset($attributes['first_leg_sd_ref']) ? $this->describe('SD Ref. (1st leg)', $saved['first_leg_sd_ref'], $attributes['first_leg_sd_ref']) : null,
        ]), $user);
    }

    private function describe(string $name, ?string $old, string $new): string
    {
        return $old === null ? "{$name} {$new}" : "{$name} changed from {$old} to {$new}";
    }

    /**
     * @param  array<int, string>  $saved
     */
    private function recordEvents(SapImport $sapImport, Shipment $shipment, array $saved, User $user): void
    {
        if ($saved !== []) {
            $this->recordEvent->handle($shipment, $user, __('From SAP: :values. File: :file', [
                'values' => implode(', ', $saved),
                'file' => $sapImport->file_name,
            ]));
        }
    }
}
