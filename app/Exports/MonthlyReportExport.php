<?php

namespace App\Exports;

use App\Actions\Shipments\BuildMonthlyReport;
use App\Actions\Shipments\CountTrips;
use App\Enums\PlantGroup;
use App\Models\MonitoringPeriod;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The tables of the dashboard on one sheet, in the same order.
 *
 * @phpstan-import-type MonthlyReport from BuildMonthlyReport
 * @phpstan-import-type TripCount from CountTrips
 *
 * @phpstan-type Source array{title: string, plantIds: list<int>}
 */
class MonthlyReportExport extends TypedValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    /** The columns of TripCount, with their titles. */
    private const array WAREHOUSE = [
        'dispatched' => 'Dispatched trips', 'dispatchedQuantity' => 'Dispatched qty',
        'forDispatch' => 'For dispatch trips', 'forDispatchQuantity' => 'For dispatch qty',
        'newlyBooked' => 'Newly booked trips', 'newlyBookedQuantity' => 'Newly booked qty',
    ];

    private const array VESSEL = [
        'atOriginPort' => 'At port of origin', 'inTransit' => 'In transit',
        'atDestinationPort' => 'At dest. port', 'delivered' => 'Delivered', 'dispatched' => 'Total trips',
    ];

    /** @var list<list<int|string|null>> */
    private array $rows = [];

    /** @var array<int, 'title'|'header'|'total'> The rows to style, by row number. */
    private array $styles = [];

    /**
     * @param  MonthlyReport  $report
     */
    public function __construct(private array $report, private string $month)
    {
        $own = $this->sources(PlantGroup::KalawaanMarilao);
        $tollers = $this->sources(PlantGroup::Toller);

        $this->add([__('Monthly report, :month', ['month' => MonitoringPeriod::label($month)])], 'title');
        $this->add([__('As of :date', ['date' => now()->format('M j, Y g:i A')])]);

        if ($report['carriedOver'] > 0) {
            $this->add([__('Not counted here: :count trips carried over from earlier months', ['count' => $report['carriedOver']])]);
        }

        $this->addTable('Kalawaan and Marilao to VisMin: warehouse status', self::WAREHOUSE, $own);
        $this->addTable('Kalawaan and Marilao to VisMin: vessel status, in trips', self::VESSEL, $own);
        $this->addTable('Tollers to VisMin: warehouse status', self::WAREHOUSE, $tollers);
        $this->addTable('Tollers to VisMin: vessel status, in trips', self::VESSEL, $tollers);

        $all = [...$own, ['title' => 'Tollers', 'plantIds' => array_merge(...array_column($tollers, 'plantIds'))]];
        $this->addTable('All shipments to VisMin: warehouse status', self::WAREHOUSE, $all);
        $this->addTable('All shipments to VisMin: vessel status, in trips', self::VESSEL, $all);
    }

    /**
     * @return list<list<int|string|null>>
     */
    public function array(): array
    {
        return $this->rows;
    }

    public function title(): string
    {
        return $this->month;
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return ['A' => 22, 'B' => 18, ...array_fill_keys(range('C', 'H'), 19)];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('C1:H'.count($this->rows))->getNumberFormat()->setFormatCode('#,##0');

        $bold = ['font' => ['bold' => true]];
        $fill = fn (string $color): array => [...$bold, 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color]]];

        return array_map(fn (string $style): array => match ($style) {
            'title' => $bold,
            'header' => $fill('D9EAD3'),
            'total' => $fill('F3F3F3'),
        }, $this->styles);
    }

    /**
     * @return list<Source>
     */
    private function sources(PlantGroup $group): array
    {
        return array_values(array_map(
            fn (array $plant): array => ['title' => trim("{$plant['code']} {$plant['name']}"), 'plantIds' => [$plant['id']]],
            array_filter($this->report['plants'], fn (array $plant): bool => $plant['group'] === $group),
        ));
    }

    /**
     * @param  non-empty-array<string, string>  $columns
     * @param  list<Source>  $sources
     */
    private function addTable(string $title, array $columns, array $sources): void
    {
        $this->add([]);
        $this->add([$title], 'title');
        $this->add(['Source', 'Destination', ...array_values($columns)], 'header');

        foreach ($sources as $source) {
            foreach ($this->report['destinations'] as $destination) {
                $this->add([$source['title'], $destination['name'], ...$this->sums($columns, $source['plantIds'], $destination['id'])]);
            }
        }

        $this->add(['Total', null, ...$this->sums($columns, array_merge(...array_column($sources, 'plantIds')))], 'total');
    }

    /**
     * @param  non-empty-array<string, string>  $columns
     * @param  list<int>  $plantIds
     * @return list<int>
     */
    private function sums(array $columns, array $plantIds, ?int $destinationId = null): array
    {
        $trips = array_filter($this->report['trips'], fn (array $trip): bool => in_array($trip['plantId'], $plantIds, true)
            && ($destinationId === null || $trip['destinationId'] === $destinationId));

        return array_map(fn (string $column): int => (int) array_sum(array_column($trips, $column)), array_keys($columns));
    }

    /**
     * @param  list<int|string|null>  $row
     * @param  'title'|'header'|'total'|null  $style
     */
    private function add(array $row, ?string $style = null): void
    {
        $this->rows[] = $row === [] ? [null] : $row;

        if ($style !== null) {
            $this->styles[count($this->rows)] = $style;
        }
    }
}
