<?php

namespace App\Http\Controllers;

use App\Actions\Sap\DecideSapRow;
use App\Actions\Sap\ReadSapCase;
use App\Actions\Sap\RecheckSapRows;
use App\Enums\SapImportStatus;
use App\Http\Requests\DecideSapRowRequest;
use App\Http\Requests\FilterSapRowsRequest;
use App\Models\MonitoringPeriod;
use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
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
        $months = MonitoringPeriod::openOptions(array_map(
            fn (int $offset): string => now()->startOfMonth()->addMonths($offset)->format('Y-m'),
            [-2, -1, 1, 2],
        ));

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
            'trips' => $case['trips']->map(fn (Shipment $trip): array => [
                'id' => $trip->id,
                'month' => $trip->period === null ? null : MonitoringPeriod::label($trip->period->month),
                'cvRef' => $trip->cv_ref,
                'sdRef' => $trip->first_leg_sd_ref,
                'replacesCv' => $trip->cv_ref_clean !== null && $trip->cv_ref_clean !== $row->cv_ref_clean,
                'replacesSd' => $trip->first_leg_sd_ref !== null && $row->sd_ref !== null && mb_strtoupper($trip->first_leg_sd_ref) !== mb_strtoupper($row->sd_ref),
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
            'month' => MonitoringPeriod::working(),
            'months' => $months,
        ]);
    }

    public function update(DecideSapRowRequest $request, SapImport $sapImport, SapImportRow $row, DecideSapRow $decideRow): RedirectResponse
    {
        $decideRow->handle($row, $request->choice(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return $this->toList($sapImport);
    }

    private function toList(SapImport $sapImport): RedirectResponse
    {
        return to_route('sap.show', [$sapImport, 'show' => FilterSapRowsRequest::TO_DECIDE]);
    }
}
