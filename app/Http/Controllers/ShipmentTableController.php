<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\ListTableRows;
use App\Enums\MonthStatus;
use App\Enums\PermissionName;
use App\Enums\TableColumn;
use App\Http\Requests\FilterShipmentsRequest;
use App\Http\Requests\FilterTableRequest;
use App\Models\Destination;
use App\Models\MonitoringPeriod;
use App\Models\PierStatus;
use App\Models\ReportExport;
use App\Models\ShippingLine;
use App\Models\SourcePlant;
use App\Models\StoItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The columns of the Excel file, one row for each item on a trip. Items that are
 * not on a trip yet come last. The table is read-only.
 */
class ShipmentTableController extends Controller
{
    public function __invoke(FilterTableRequest $request, ListTableRows $listRows): Response
    {
        Gate::authorize(PermissionName::ViewReports);

        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();
        $month = $request->month();
        $totals = $listRows->totals($filters, $user);
        $columns = TableColumn::visibleTo($user);

        return Inertia::render('shipments/table', [
            'rows' => $listRows->handle($filters, $user)
                ->paginate(50, total: $totals['rows'])
                ->withQueryString()
                ->through(fn (StoItem $item): array => [
                    'key' => "{$item->id}-{$item->tableAllocation?->id}",
                    'shipmentId' => $item->tableAllocation?->shipment_id,
                    'stoId' => $item->dr?->sto_id,
                    'values' => $this->texts($listRows->values($item, $columns)),
                ]),
            'totals' => $totals,
            'filters' => $filters,
            'labels' => array_combine(
                array_column($columns, 'value'),
                array_map(fn (TableColumn $column): string => $column->label(), $columns),
            ),
            'months' => [
                ...MonitoringPeriod::filterOptions($month),
                ['value' => FilterShipmentsRequest::ALL_MONTHS, 'label' => __('All months')],
            ],
            'closedMonth' => $month !== null && MonitoringPeriod::statusOf($month) === MonthStatus::Closed
                ? MonitoringPeriod::label($month)
                : null,
            'plants' => SourcePlant::choices(SourcePlant::query()),
            'destinations' => Destination::choices(Destination::query()->visibleTo($user)),
            'shippingLines' => ShippingLine::choices(ShippingLine::query()),
            'pierStatuses' => PierStatus::choices(PierStatus::query()->orderBy('sort_order')),
            'canOpen' => $user->can(PermissionName::ViewShipments),
            'export' => $user->can('create', ReportExport::class) ? [
                'isLarge' => $totals['rows'] > TableExportController::MAX_ROWS_NOW,
                'file' => $this->exportFile($user),
            ] : null,
        ]);
    }

    /**
     * @param  array<string, CarbonInterface|int|string|null>  $values
     * @return array<string, string|null>
     */
    private function texts(array $values): array
    {
        return array_map(fn (CarbonInterface|int|string|null $value): ?string => match (true) {
            $value instanceof CarbonInterface => $value->format('M j, Y'),
            is_int($value) => number_format($value),
            default => $value,
        }, $values);
    }

    /**
     * The large file this user asked for, if any.
     *
     * @return array<string, mixed>|null
     */
    private function exportFile(User $user): ?array
    {
        $reportExport = ReportExport::query()->whereBelongsTo($user)->latest('id')->first();

        return $reportExport === null || $reportExport->isExpired() ? null : [
            'id' => $reportExport->id,
            'name' => $reportExport->file_name,
            'rows' => $reportExport->total_rows,
            'status' => $reportExport->status,
            'date' => $reportExport->created_at?->format('M j, Y g:i A'),
        ];
    }
}
