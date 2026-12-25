<?php

namespace App\Http\Controllers;

use App\Actions\Sap\FindSapColumns;
use App\Actions\Sap\QueueSapFile;
use App\Actions\Sap\RememberSapColumns;
use App\Actions\Sap\UploadSapFile;
use App\Enums\SapField;
use App\Enums\SapImportStatus;
use App\Enums\SapMatchResult;
use App\Http\Requests\FilterSapRowsRequest;
use App\Http\Requests\MapSapColumnsRequest;
use App\Http\Requests\UploadSapRequest;
use App\Models\MonitoringPeriod;
use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\Shipment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Upload a SAP file, choose its columns if needed, and see how each row
 * compares with the system. This page saves nothing to the STOs or containers.
 */
class SapImportController extends Controller
{
    public function index(): Response|RedirectResponse
    {
        Gate::authorize('viewAny', SapImport::class);

        $uploads = SapImport::query()
            ->withCount([
                'rows as to_confirm_count' => fn ($query) => $query->clear(),
                'rows as to_decide_count' => fn ($query) => $query->needingDecision(),
                'rows as done_count' => fn ($query) => $query->whereNotNull('decision'),
                'rows as no_change_count' => fn ($query) => $query->whereNull('decision')->where('result', SapMatchResult::NoChange),
                'rows as unmatched_count' => fn ($query) => $query->whereNull('decision')->where('result', SapMatchResult::Unmatched),
            ])
            ->orderByDesc('id')
            ->paginate(20);

        if ($uploads->currentPage() > $uploads->lastPage()) {
            return redirect($uploads->url($uploads->lastPage()));
        }

        return Inertia::render('sap/index', [
            'uploads' => $uploads->through(fn (SapImport $sapImport): array => [
                'id' => $sapImport->id,
                'fileName' => $sapImport->file_name,
                'user' => $sapImport->user_name,
                'date' => $sapImport->created_at?->format('M j, Y g:i A'),
                'status' => $sapImport->status,
                'counts' => $sapImport->status === SapImportStatus::Ready ? [
                    ['label' => 'saved', 'total' => $sapImport->getAttribute('done_count')],
                    ['label' => 'to confirm', 'total' => $sapImport->getAttribute('to_confirm_count')],
                    ['label' => 'to decide', 'total' => $sapImport->getAttribute('to_decide_count')],
                    ['label' => 'no change', 'total' => $sapImport->getAttribute('no_change_count')],
                    ['label' => 'not matched', 'total' => $sapImport->getAttribute('unmatched_count')],
                ] : [],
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

    public function show(FilterSapRowsRequest $request, SapImport $sapImport, FindSapColumns $findColumns): Response|RedirectResponse
    {
        Gate::authorize('view', $sapImport);

        $filter = $request->filter();
        $rows = $sapImport->rows()
            ->when($filter !== '', fn (Builder $query) => match ($filter) {
                FilterSapRowsRequest::TO_CONFIRM => $query->clear(),
                FilterSapRowsRequest::TO_DECIDE => $query->needingDecision(),
                FilterSapRowsRequest::DONE => $query->whereNotNull('decision'),
                default => $query->where('result', $filter),
            })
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
                'rowsToSave' => $sapImport->rows_to_save,
                'rowsDone' => $sapImport->rows_done,
                'rowsChanged' => $sapImport->rows_changed,
                'canChange' => Gate::allows('update', $sapImport),
                'canConfirm' => Gate::allows('confirm', $sapImport),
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
            'filter' => $filter,
            'open' => $isReady ? [
                '' => $sapImport->rows()->count(),
                FilterSapRowsRequest::TO_CONFIRM => $sapImport->rows()->clear()->count(),
                FilterSapRowsRequest::TO_DECIDE => $sapImport->rows()->needingDecision()->count(),
                FilterSapRowsRequest::DONE => $sapImport->rows()->whereNotNull('decision')->count(),
            ] : null,
            'replacing' => $isReady ? $sapImport->rows()->clear()->where('result', SapMatchResult::Conflict)->count() : 0,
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
            'id' => $row->id,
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
            'needsDecision' => $row->needsDecision(),
            'decision' => $row->decision === null ? null : [
                'label' => $row->decision->label(),
                'user' => $row->decided_by_name,
                'date' => $row->decided_at?->format('M j, Y g:i A'),
            ],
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
