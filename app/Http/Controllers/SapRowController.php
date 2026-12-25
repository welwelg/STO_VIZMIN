<?php

namespace App\Http\Controllers;

use App\Actions\Sap\DecideSapRow;
use App\Actions\Sap\ReadSapCase;
use App\Actions\Sap\RecheckSapRows;
use App\Enums\SapImportStatus;
use App\Enums\SapMatchResult;
use App\Http\Requests\DecideSapRowRequest;
use App\Http\Requests\FilterSapRowsRequest;
use App\Models\MonitoringPeriod;
use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\StoDr;
use App\Models\StoItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Decide a row of a SAP file that has more than one possible answer.
 */
class SapRowController extends Controller
{
    public function edit(SapImport $sapImport, SapImportRow $row, RecheckSapRows $recheckRows, ReadSapCase $readCase): Response|RedirectResponse
    {
        Gate::authorize('confirm', $sapImport);

        if ($sapImport->status === SapImportStatus::Ready) {
            $recheckRows->handle($sapImport, [(string) $row->sto_number]);
            $row->refresh();
        }

        if ($sapImport->status !== SapImportStatus::Ready || ! $row->needsDecision()) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('There is nothing to choose for this row now.')]);

            return $this->toList($sapImport);
        }

        $case = $readCase->handle($row);

        return Inertia::render('sap/decide', [
            'upload' => ['id' => $sapImport->id, 'fileName' => $sapImport->file_name],
            'row' => [
                'id' => $row->id,
                'lines' => $row->sameCase()->orderBy('line')->pluck('line'),
                'sto' => $row->sto_number,
                'dr' => $row->dr_number,
                'cvRef' => $row->cv_ref,
                'sdRef' => $row->sd_ref,
                'label' => $row->result->label(),
                'reason' => $row->reason,
                'token' => $case['token'],
            ],
            'drs' => $row->asksDr() ? $case['sto']->drs->whereNull('dr_number')->values()->map(fn (StoDr $dr): array => [
                'id' => $dr->id,
                'items' => $dr->items->map(fn (StoItem $item): array => [
                    'code' => $item->product?->item_code,
                    'quantity' => $item->quantity,
                ]),
                'trips' => $dr->items->flatMap->allocations->pluck('shipment_id')->unique()->sort()->values(),
            ]) : null,
            'canKeep' => $row->result === SapMatchResult::Conflict,
            'savedTrip' => $row->shipment_id,
            'trips' => $case['trips']->map(fn (Shipment $trip): array => [
                'id' => $trip->id,
                'month' => $trip->period === null ? null : MonitoringPeriod::label($trip->period->month),
                'cvRef' => $trip->cv_ref,
                'sdRef' => $trip->sd_ref,
                'replacesCv' => $trip->cv_ref_clean !== null && $trip->cv_ref_clean !== $row->cv_ref_clean,
                'replacesSd' => $trip->sd_ref !== null && $row->sd_ref !== null && mb_strtoupper($trip->sd_ref) !== mb_strtoupper($row->sd_ref),
                'otherStos' => $trip->allocations->pluck('item.dr.sto')
                    ->where('id', '!=', $row->sto_id)
                    ->pluck('sto_number')->unique()->values(),
            ]),
            'items' => $case['items']->map(fn (StoItem $item): array => [
                'id' => $item->id,
                'dr' => $item->dr?->dr_number,
                'code' => $item->product?->item_code,
                'description' => $item->product?->description,
                'quantity' => $item->quantity,
                'suggested' => $case['quantities'][$item->id],
                'loads' => $item->allocations->map(fn (ShipmentAllocation $load): array => [
                    'trip' => $load->shipment_id,
                    'quantity' => $load->quantity,
                ]),
            ]),
            'month' => now()->format('Y-m'),
            'months' => MonitoringPeriod::options(array_map(
                fn (int $offset): string => now()->startOfMonth()->addMonths($offset)->format('Y-m'),
                [-2, -1, 1, 2],
            )),
        ]);
    }

    public function update(DecideSapRowRequest $request, SapImport $sapImport, SapImportRow $row, DecideSapRow $decideRow): RedirectResponse
    {
        $decideRow->handle($row, $request->choice(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        // With the DR known, the same row can still need a container.
        return $row->refresh()->needsDecision()
            ? to_route('sap.rows.edit', [$sapImport, $row])
            : $this->toList($sapImport);
    }

    private function toList(SapImport $sapImport): RedirectResponse
    {
        return to_route('sap.show', [$sapImport, 'show' => FilterSapRowsRequest::TO_DECIDE]);
    }
}
