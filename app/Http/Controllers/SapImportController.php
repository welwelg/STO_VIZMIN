<?php

namespace App\Http\Controllers;

use App\Actions\Sap\FindSapColumns;
use App\Actions\Sap\QueueSapFile;
use App\Actions\Sap\RememberSapColumns;
use App\Actions\Sap\UploadSapFile;
use App\Enums\SapField;
use App\Enums\SapImportStatus;
use App\Enums\SapMatchResult;
use App\Http\Requests\MapSapColumnsRequest;
use App\Http\Requests\UploadSapRequest;
use App\Models\MonitoringPeriod;
use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\Shipment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Upload a SAP file, choose its columns if needed, and see how each row
 * compares with the system. Nothing is saved to the STOs or containers.
 */
class SapImportController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', SapImport::class);

        return Inertia::render('sap/index', [
            'uploads' => SapImport::query()->orderByDesc('id')->limit(20)->get()
                ->map(fn (SapImport $sapImport): array => [
                    'id' => $sapImport->id,
                    'fileName' => $sapImport->file_name,
                    'user' => $sapImport->user_name,
                    'date' => $sapImport->created_at?->format('M j, Y g:i A'),
                    'status' => $sapImport->status,
                    'totalRows' => $sapImport->total_rows,
                ]),
        ]);
    }

    public function store(UploadSapRequest $request, UploadSapFile $uploadFile): RedirectResponse
    {
        $sapImport = $uploadFile->handle($request->file('file'), $request->user());

        if (! $sapImport->wasRecentlyCreated) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('This file was uploaded before, on :date by :user. It is compared with the system again.', [
                'date' => $sapImport->created_at?->format('M j, Y'),
                'user' => $sapImport->user_name,
            ])]);
        }

        return to_route('sap.show', $sapImport);
    }

    public function show(SapImport $sapImport, FindSapColumns $findColumns): Response|RedirectResponse
    {
        Gate::authorize('view', $sapImport);

        $rows = $sapImport->rows()
            ->with('shipment.period', 'otherShipment.period')
            ->paginate(50)
            ->withQueryString();

        if ($rows->currentPage() > $rows->lastPage()) {
            return redirect($rows->url($rows->lastPage()));
        }

        $counts = $sapImport->rows()->reorder()->groupBy('result')->selectRaw('result, count(*) as total')->pluck('total', 'result');
        $isReady = $sapImport->status === SapImportStatus::Ready;

        return Inertia::render('sap/show', [
            'upload' => [
                'id' => $sapImport->id,
                'fileName' => $sapImport->file_name,
                'user' => $sapImport->user_name,
                'date' => $sapImport->created_at?->format('M j, Y g:i A'),
                'status' => $sapImport->status,
                'isInProgress' => $sapImport->status->isInProgress(),
                'sheet' => $sapImport->sheet,
                'otherSheets' => $sapImport->other_sheets ?? [],
                'totalRows' => $sapImport->total_rows,
                'checkedRows' => $sapImport->checked_rows,
                'checkedAt' => $sapImport->finished_at?->format('M j, Y g:i A'),
                'error' => $sapImport->error,
            ],
            'columns' => array_map(fn (array $column): array => [
                'value' => $column['letter'],
                'label' => "{$column['letter']}: {$column['title']}",
            ], $sapImport->columns ?? []),
            'fields' => array_map(fn (SapField $field): array => [
                'name' => $field->value,
                'label' => $field->label(),
                'required' => $field->isRequired(),
            ], SapField::cases()),
            'mapping' => (object) ($sapImport->mapping ?? $findColumns->suggest($sapImport->columns ?? [])),
            'counts' => $isReady ? array_map(fn (SapMatchResult $result): array => [
                'result' => $result,
                'label' => $result->label(),
                'total' => (int) $counts->get($result->value, 0),
            ], SapMatchResult::cases()) : [],
            'askedTrips' => $isReady ? $sapImport->rows()->where('asks_trip', true)->count() : 0,
            'rows' => $isReady ? $rows->through(fn (SapImportRow $row): array => $this->row($row)) : null,
        ]);
    }

    /**
     * Read the file again with the columns the user chose.
     */
    public function update(
        MapSapColumnsRequest $request,
        SapImport $sapImport,
        QueueSapFile $queueFile,
        RememberSapColumns $rememberColumns,
    ): RedirectResponse {
        if ($queueFile->handle($sapImport, $request->mapping())) {
            $rememberColumns->handle($sapImport->columns ?? [], $request->mapping());
        }

        return to_route('sap.show', $sapImport);
    }

    public function destroy(SapImport $sapImport): RedirectResponse
    {
        Gate::authorize('delete', $sapImport);

        $sapImport->delete();
        Storage::disk('local')->delete($sapImport->path);

        return to_route('sap.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(SapImportRow $row): array
    {
        return [
            'line' => $row->line,
            'sto' => $row->sto_number,
            'dr' => $row->dr_number,
            'item' => $row->item_code,
            'quantity' => $row->quantity,
            'result' => $row->result,
            'label' => $row->result->label(),
            'reason' => $row->reason,
            'asksTrip' => $row->asks_trip,
            'old' => $row->old_values,
            'new' => $row->new_values,
            'trip' => $this->trip($row->shipment),
            'otherTrip' => $this->trip($row->otherShipment),
        ];
    }

    /**
     * @return array{id: int, month: string|null}|null
     */
    private function trip(?Shipment $shipment): ?array
    {
        return $shipment === null ? null : [
            'id' => $shipment->id,
            'month' => $shipment->period === null ? null : MonitoringPeriod::label($shipment->period->month),
        ];
    }
}
