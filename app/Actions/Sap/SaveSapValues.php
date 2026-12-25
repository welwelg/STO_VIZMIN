<?php

namespace App\Actions\Sap;

use App\Actions\Shipments\RecordShipmentEvent;
use App\Actions\Shipments\UpdateShipment;
use App\Actions\Stos\SaveSto;
use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\Shipment;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Writes the numbers of a SAP row on its trip and DR, with the same rules as
 * the STO and container pages. The caller holds the trip and STO.
 */
class SaveSapValues
{
    public function __construct(
        private UpdateShipment $updateShipment,
        private SaveSto $saveSto,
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
        $saved = $shipment->only(['cv_ref', 'sd_ref']);
        $attributes = [];

        if ($shipment->cv_ref_clean !== Shipment::cleanCvRef($values['cv_ref'])) {
            $attributes['cv_ref'] = $values['cv_ref'];
        }

        if ($values['sd_ref'] !== null && Str::upper((string) $shipment->sd_ref) !== Str::upper($values['sd_ref'])) {
            $attributes['sd_ref'] = $values['sd_ref'];
        }

        if ($attributes !== []) {
            $this->updateShipment->handle($shipment, $shipment->version, $attributes, null, $user);
        }

        $this->recordEvents($sapImport, $shipment, array_filter([
            isset($attributes['cv_ref']) ? $this->describe('CV Ref.', $saved['cv_ref'], $attributes['cv_ref']) : null,
            isset($attributes['sd_ref']) ? $this->describe('SD Ref.', $saved['sd_ref'], $attributes['sd_ref']) : null,
        ]), $user);

        if ($values['dr_number'] !== null && $row->sto_dr_id !== null) {
            $this->saveDrNumber($sapImport, StoDr::query()->findOrFail($row->sto_dr_id), $values['dr_number'], $user);
        }
    }

    /**
     * Give a DR to follow its number.
     *
     * @throws ValidationException
     */
    public function saveDrNumber(SapImport $sapImport, StoDr $dr, string $number, User $user): void
    {
        if ($dr->dr_number !== null) {
            return;
        }

        $sto = Sto::query()->findOrFail($dr->sto_id);

        $this->saveSto->handle($sto, [], array_map(
            fn (array $input): array => $input['id'] === $dr->id ? [...$input, 'dr_number' => $number] : $input,
            $sto->drInputs(),
        ), $sto->version);

        $trips = Shipment::query()->whereHas('allocations.item', fn ($query) => $query->where('sto_dr_id', $dr->id))->get();

        foreach ($trips as $trip) {
            $this->recordEvents($sapImport, $trip, ["DR {$number} for STO {$sto->sto_number}"], $user);
        }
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
