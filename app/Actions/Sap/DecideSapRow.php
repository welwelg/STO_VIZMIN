<?php

namespace App\Actions\Sap;

use App\Actions\Shipments\MoveLoad;
use App\Enums\SapDecision;
use App\Enums\SapImportStatus;
use App\Enums\SapMatchResult;
use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\Shipment;
use App\Models\Sto;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves what the user chose for a row with more than one possible answer. SAP
 * has a row for each item, so the rows with the same numbers follow.
 *
 * @phpstan-import-type SapCase from ReadSapCase
 *
 * @phpstan-type SapChoice array{token: string, choice: string|null, dr_id: int|null, month: string, quantities: array<int, int>}
 */
class DecideSapRow
{
    public const string KEEP = 'keep';

    public const string NEW_TRIP = 'new';

    public function __construct(
        private ReadSapCase $readCase,
        private RecheckSapRows $recheckRows,
        private MoveLoad $moveLoad,
        private SaveSapValues $saveValues,
    ) {}

    /**
     * @param  SapChoice  $input  The choice is KEEP, NEW_TRIP or a trip ID.
     *
     * @throws ValidationException
     */
    public function handle(SapImportRow $row, array $input, User $user): void
    {
        // Read before the transaction starts, so the first thing it sees is the
        // held, latest state.
        $trips = $row->sto_id === null ? collect() : $this->readCase->handle($row)['trips'];
        $stoIds = $trips->flatMap(fn (Shipment $trip) => $trip->allocations->pluck('item.dr.sto_id'))->push($row->sto_id)->filter()->unique();

        $isSaved = DB::transaction(function () use ($row, $input, $user, $trips, $stoIds): bool {
            $sapImport = SapImport::query()->whereKey($row->sap_import_id)->lockForUpdate()->firstOrFail();
            Shipment::query()->whereKey($trips->pluck('id')->all())->orderBy('id')->lockForUpdate()->get(['id']);
            Sto::query()->whereKey($stoIds->all())->orderBy('id')->lockForUpdate()->get(['id']);

            if ($sapImport->status !== SapImportStatus::Ready || $row->refresh()->decision !== null) {
                return false;
            }

            $this->recheckRows->handle($sapImport, [(string) $row->sto_number]);

            if (! $row->refresh()->needsDecision()) {
                return false;
            }

            $case = $this->readCase->handle($row);

            // The rows are up to date now, so the page can show what changed.
            if ($case['token'] !== $input['token']) {
                return false;
            }

            if ($row->asksDr()) {
                $this->saveDr($sapImport, $row, $case, $input['dr_id'], $user);
            } else {
                $this->saveTrip($sapImport, $row, $case, $input, $user);
            }

            $this->recheckRows->handle($sapImport, $this->recheckRows->related($sapImport, [(string) $row->sto_number]));

            return true;
        });

        if (! $isSaved) {
            throw ValidationException::withMessages([
                'token' => __('This row, its STO or its container changed after you opened it, so nothing was saved. The page now shows the latest. Check it, then choose again.'),
            ]);
        }
    }

    /**
     * Only the number of the DR. With it, the row is compared again and can
     * still need a container.
     *
     * @param  SapCase  $case
     */
    private function saveDr(SapImport $sapImport, SapImportRow $row, array $case, ?int $drId, User $user): void
    {
        $dr = $case['sto']->drs->whereNull('dr_number')->firstWhere('id', $drId);

        if ($dr === null) {
            throw ValidationException::withMessages(['dr_id' => __('Choose the DR that gets this number.')]);
        }

        $this->saveValues->saveDrNumber($sapImport, $dr, (string) $row->new_values['dr_number'], $user);
    }

    /**
     * @param  SapCase  $case
     * @param  SapChoice  $input
     */
    private function saveTrip(SapImport $sapImport, SapImportRow $row, array $case, array $input, User $user): void
    {
        $keeps = $input['choice'] === self::KEEP && $row->result === SapMatchResult::Conflict;
        $shipment = $keeps
            ? $case['trips']->firstWhere('id', $row->shipment_id)
            : $case['trips']->firstWhere('id', (int) $input['choice']);

        if ($shipment === null && $input['choice'] !== self::NEW_TRIP) {
            throw ValidationException::withMessages(['choice' => __('Choose one of these.')]);
        }

        if (! $keeps) {
            $quantities = array_intersect_key($input['quantities'], array_flip($case['items']->modelKeys()));

            if (count($quantities) < $case['items']->count()) {
                throw ValidationException::withMessages(['quantities' => __('Enter the quantity of every item. Use 0 for an item that is not inside.')]);
            }

            // With several CVs, the other containers with a CV have their own share.
            $source = $row->result === SapMatchResult::MultipleMatch ? null : $row->shipment_id;
            $shipment = $this->moveLoad->handle($shipment, $quantities, $source, $input['month'], $user);
        }

        $this->saveValues->handle($sapImport, $row, $shipment, ! $keeps, $user);

        $row->sameCase()->update([
            'shipment_id' => $shipment->id,
            'decision' => $keeps ? SapDecision::Kept : SapDecision::Saved,
            'decided_by' => $user->id,
            'decided_by_name' => $user->name,
            'decided_at' => now(),
        ]);
    }
}
