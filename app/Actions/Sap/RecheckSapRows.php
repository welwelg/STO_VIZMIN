<?php

namespace App\Actions\Sap;

use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\ShipmentAllocation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Compares the open rows of an upload with the system as it is now. Rows with a
 * decision stay as they were decided.
 *
 * @phpstan-import-type SapMatch from MatchSapRows
 */
class RecheckSapRows
{
    public function __construct(private MatchSapRows $matchRows) {}

    /**
     * @param  list<string>|null  $stoNumbers  Null checks the whole file.
     * @return list<int> The IDs of the rows that mean something else now.
     */
    public function handle(SapImport $sapImport, ?array $stoNumbers = null): array
    {
        $rows = $sapImport->rows()
            ->when($stoNumbers !== null, fn (Builder $query) => $query
                ->whereIn('sto_number', $this->related($sapImport, $stoNumbers ?? [])))
            ->get();
        $checked = $stoNumbers === null ? null : array_flip(array_map(mb_strtoupper(...), $stoNumbers));

        $matches = $this->matchRows->handle(array_values($rows->map(fn (SapImportRow $row): array => [
            'line' => $row->line,
            'sto' => (string) $row->sto_number,
            'dr' => (string) $row->dr_number,
            'cv' => (string) $row->cv_ref,
            'sd' => (string) $row->sd_ref,
            'item' => (string) $row->item_code,
            'quantity' => (string) $row->quantity,
        ])->all()), function (): void {});

        // Together, because saving thousands of rows one by one takes minutes.
        return DB::transaction(function () use ($rows, $matches, $checked): array {
            $changed = [];

            foreach ($rows->values() as $index => $row) {
                // The other rows were only needed to understand these.
                if ($row->decision !== null || ($checked !== null && ! isset($checked[mb_strtoupper((string) $row->sto_number)]))) {
                    continue;
                }

                $before = $row->meaning();
                $row->forceFill($matches[$index]);

                if ($before !== $row->meaning()) {
                    $changed[] = $row->id;
                } elseif (! $row->isDirty('reason')) {
                    continue;
                }

                // Someone can decide the row at this moment. Then it stays so.
                SapImportRow::query()->whereKey($row->id)->whereNull('decision')->toBase()->update($row->getDirty());
            }

            return $changed;
        });
    }

    /**
     * The STOs that can change each other's result: those with the same CV in
     * the file, and those that share a trip.
     *
     * @param  list<string>  $stoNumbers
     * @return list<string>
     */
    public function related(SapImport $sapImport, array $stoNumbers): array
    {
        $loads = fn () => ShipmentAllocation::query()->toBase()
            ->join('sto_items', 'sto_items.id', '=', 'shipment_allocations.sto_item_id')
            ->join('sto_drs', 'sto_drs.id', '=', 'sto_items.sto_dr_id')
            ->join('stos', 'stos.id', '=', 'sto_drs.sto_id');
        $sameCv = $sapImport->rows()->reorder()
            ->whereIn('cv_ref_clean', $sapImport->rows()->reorder()
                ->whereIn('sto_number', $stoNumbers)->whereNotNull('cv_ref_clean')->distinct()->pluck('cv_ref_clean'))
            ->whereNotNull('sto_number')
            ->distinct()
            ->pluck('sto_number');
        $sameTrip = $loads()
            ->whereIn('shipment_id', $loads()->whereIn('sto_number', $stoNumbers)->distinct()->pluck('shipment_id'))
            ->distinct()
            ->pluck('sto_number');

        return array_map(strval(...), array_values(array_unique([...$stoNumbers, ...$sameCv->all(), ...$sameTrip->all()])));
    }
}
