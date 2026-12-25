<?php

namespace App\Actions\Sap;

use App\Enums\SapDecision;
use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\Shipment;
use App\Models\Sto;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the clear matches of one trip. Rows that mean something else since the
 * preview are updated and left for the user, so a newer value is never lost.
 */
class ConfirmSapTrip
{
    public function __construct(
        private RecheckSapRows $recheckRows,
        private SaveSapValues $saveValues,
    ) {}

    /**
     * @param  Collection<int, SapImportRow>  $rows  The clear rows of this trip.
     * @return int The number of rows saved.
     *
     * @throws ValidationException
     */
    public function handle(SapImport $sapImport, int $shipmentId, Collection $rows, User $user): int
    {
        return DB::transaction(function () use ($sapImport, $shipmentId, $rows, $user): int {
            // Held first, so what is read next is the latest and stays so.
            $shipment = Shipment::query()->whereKey($shipmentId)->lockForUpdate()->first();
            Sto::query()->whereKey($rows->pluck('sto_id')->unique()->all())->orderBy('id')->lockForUpdate()->get(['id']);

            $changed = $this->recheckRows->handle(
                $sapImport,
                array_values($rows->map(fn (SapImportRow $row): string => (string) $row->sto_number)->unique()->all()),
            );
            $rows = SapImportRow::query()
                ->whereKey(array_diff($rows->modelKeys(), $changed))
                ->clear()
                ->orderBy('line')
                ->get();

            if ($shipment === null || $rows->isEmpty()) {
                return 0;
            }

            foreach ($rows->unique(fn (SapImportRow $row): string => json_encode([$row->new_values, $row->sto_dr_id], JSON_THROW_ON_ERROR)) as $row) {
                $this->saveValues->handle($sapImport, $row, $shipment, false, $user);
            }

            return SapImportRow::query()->whereKey($rows->modelKeys())->update([
                'decision' => SapDecision::Saved,
                'decided_by' => $user->id,
                'decided_by_name' => $user->name,
                'decided_at' => now(),
            ]);
        });
    }
}
