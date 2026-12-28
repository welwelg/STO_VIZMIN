<?php

namespace App\Exports;

use App\Actions\Shipments\BuildMonthlyReport;
use App\Actions\Shipments\CountTrips;
use App\Enums\PlantGroup;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The tables of the dashboard on one sheet, laid out like the monthly Excel
 * file of the team: the warehouse status on the left, the vessel status beside
 * it on the right, and the vessel status of all the plants below that.
 *
 * @phpstan-import-type MonthlyReport from BuildMonthlyReport
 * @phpstan-import-type TripCount from CountTrips
 *
 * @phpstan-type Source array{title: string, plantIds: list<int>}
 */
class MonthlyReportExport extends TypedValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    /** Each status has two columns of WAREHOUSE. */
    private const array WAREHOUSE_STATUSES = ['DISPATCHED', 'FOR DISPATCH', 'NEWLY BOOKED'];

    /** The columns of TripCount, with their titles. */
    private const array WAREHOUSE = [
        'dispatched' => '# OF TRIPS', 'dispatchedQuantity' => 'STO QTY',
        'forDispatch' => '# OF TRIPS', 'forDispatchQuantity' => 'STO QTY',
        'newlyBooked' => '# OF TRIPS', 'newlyBookedQuantity' => 'STO QTY',
    ];

    private const array VESSEL = [
        'atOriginPort' => 'AT PORT OF ORIGIN', 'inTransit' => 'INTRANSIT TO DESTINATION PORT',
        'atDestinationPort' => 'AT DESTINATION PORT', 'delivered' => 'DELIVERED', 'dispatched' => 'TOTAL',
    ];

    /** The first column of the tables on the left and on the right. */
    private const int LEFT = 1;

    private const int LEFT_END = 8;

    private const int RIGHT = 10;

    private const int RIGHT_END = 16;

    private const string PALE = 'E2EFDA';

    private const string LIGHT = 'C6E0B4';

    private const string BRIGHT = '92D050';

    private const string DARK = '548235';

    /** The rows of a table before its first destination: its title, the statuses and the column titles. */
    private const int HEADING_ROWS = 3;

    /** @var array<int, array<int, int|string>> The values by row and column number. */
    private array $cells = [];

    /** @var list<array{string, array<string, mixed>}> The styles by range, in the order to apply them. */
    private array $styles = [];

    /** @var list<string> */
    private array $merged = [];

    /** @var list<int> The rows with column titles, which are higher. */
    private array $titleRows = [];

    /**
     * @param  MonthlyReport  $report
     */
    public function __construct(private array $report, private string $month)
    {
        $own = $this->sources(PlantGroup::KalawaanMarilao);
        $tollers = $this->sources(PlantGroup::Toller);
        $all = [...$own, ['title' => 'TOLLERS/PET', 'plantIds' => $this->plantIds($tollers)]];

        $this->put(1, self::LEFT, mb_strtoupper(Carbon::createFromFormat('!Y-m', $month)->format("F - 'Y")));
        $this->style(1, self::LEFT, 1, self::LEFT, ['font' => ['bold' => true, 'underline' => true]]);

        $this->addWarehouseTable(3, 'EX-KALAWAAN/MARILAO TO VISMIN', $own);
        $row = $this->addVesselTable(3, 'EX-LUZON TO VISMIN', $own) + 2;

        $this->addWarehouseTable($row, 'TOLLERS TO VISMIN', $tollers);
        $row = $this->addVesselTable($row, 'TOLLERS TO VISMIN', $tollers) + 2;

        $this->addGrandTotal($row, $all);
        $this->addVesselTable($row, 'TO VISMIN STO OFFSHORE', $all);
    }

    /**
     * @return list<list<int|string|null>>
     */
    public function array(): array
    {
        return array_map(fn (int $row): array => array_map(
            fn (int $column): int|string|null => $this->cells[$row][$column] ?? null,
            range(self::LEFT, self::RIGHT_END),
        ), range(1, max(1, ...array_keys($this->cells))));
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
        return [
            'A' => 22, 'B' => 16, ...array_fill_keys(range('C', 'H'), 13),
            'I' => 6,
            'J' => 17, 'K' => 16, ...array_fill_keys(range('L', 'P'), 15),
        ];
    }

    public function styles(Worksheet $sheet): null
    {
        foreach ($this->styles as [$range, $style]) {
            $sheet->getStyle($range)->applyFromArray($style);
        }

        foreach ($this->merged as $range) {
            $sheet->mergeCells($range);
        }

        foreach ($this->titleRows as $row) {
            $sheet->getRowDimension($row)->setRowHeight(48);
        }

        $sheet->setShowGridlines(false);
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(1);

        return null;
    }

    /**
     * @return list<Source>
     */
    private function sources(PlantGroup $group): array
    {
        return array_values(array_map(
            fn (array $plant): array => [
                // The team calls its own plants by code, and the tollers by name.
                'title' => mb_strtoupper($group === PlantGroup::Toller ? $plant['name'] : $plant['code'] ?? $plant['name']),
                'plantIds' => [$plant['id']],
            ],
            array_filter($this->report['plants'], fn (array $plant): bool => $plant['group'] === $group),
        ));
    }

    /**
     * @param  list<Source>  $sources
     * @return list<int>
     */
    private function plantIds(array $sources): array
    {
        return array_merge(...array_column($sources, 'plantIds'));
    }

    /**
     * @param  list<Source>  $sources
     */
    private function addWarehouseTable(int $row, string $title, array $sources): void
    {
        $first = self::LEFT;
        $last = self::LEFT_END;

        $this->addHeading($row, $first, $last, $title, array_values(self::WAREHOUSE));

        foreach (self::WAREHOUSE_STATUSES as $position => $status) {
            $this->put($row + 1, $first + 2 + $position * 2, $status);
            $this->merged[] = $this->range($row + 1, $first + 2 + $position * 2, $row + 1, $first + 3 + $position * 2);
        }

        $total = $this->addRows($row, $first, $last, array_keys(self::WAREHOUSE), $sources);

        $this->style($total, $first + 2, $total, $first + 3, $this->fill(self::LIGHT));
        $this->style($total, $first + 4, $total, $last, ['font' => ['color' => ['rgb' => 'FF0000']]]);
        // What already left is apart from what is still to go.
        $this->style($row + 1, $first + 4, $total, $first + 4, ['borders' => ['left' => ['borderStyle' => Border::BORDER_THICK]]]);
    }

    /**
     * @param  list<Source>  $sources
     * @return int The row of its total.
     */
    private function addVesselTable(int $row, string $title, array $sources): int
    {
        $first = self::RIGHT;
        $last = self::RIGHT_END;

        $this->addHeading($row, $first, $last, $title, array_values(self::VESSEL));
        $this->put($row + 1, $first + 2, 'VESSEL STATUS');
        $this->merged[] = $this->range($row + 1, $first + 2, $row + 1, $last);

        $total = $this->addRows($row, $first, $last, array_keys(self::VESSEL), $sources);

        $this->style($row, $first, $row, $last, $this->fill(self::LIGHT));
        $this->style($row + 2, $first, $total - 1, $first + 1, [...$this->fill(self::LIGHT), 'font' => ['bold' => true]]);
        $this->style($row + 2, $first + 2, $row + 2, $last, [...$this->fill(self::DARK), 'font' => ['color' => ['rgb' => 'FFFFFF']]]);

        return $total;
    }

    /**
     * The title of a table, the line for its statuses and the titles of its columns.
     *
     * @param  list<string>  $columns
     */
    private function addHeading(int $row, int $first, int $last, string $title, array $columns): void
    {
        $bold = ['font' => ['bold' => true]];

        $this->put($row, $first, $title);
        $this->merged[] = $this->range($row, $first, $row, $last);
        $this->style($row, $first, $row, $last, [...$bold, ...$this->fill(self::PALE)]);

        $this->put($row + 1, $first, 'STATUS:');
        $this->merged[] = $this->range($row + 1, $first, $row + 1, $first + 1);
        $this->style($row + 1, $first, $row + 1, $last, [...$bold, ...$this->fill(self::BRIGHT)]);
        $this->style($row + 1, $first, $row + 1, $first, ['alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);

        foreach (['Source Plant', 'Destination', ...$columns] as $position => $column) {
            $this->put($row + 2, $first + $position, $column);
        }

        $this->titleRows[] = $row + 2;
        $this->style($row + 2, $first, $row + 2, $last, [...$bold, 'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true,
        ]]);
    }

    /**
     * A row for each destination of each source, then the total.
     *
     * @param  list<string>  $columns
     * @param  list<Source>  $sources
     * @return int The row of the total.
     */
    private function addRows(int $heading, int $first, int $last, array $columns, array $sources): int
    {
        $row = $heading + self::HEADING_ROWS;
        $destinations = $this->report['destinations'];

        $this->style($heading, $first, $row + count($sources) * count($destinations), $last, ['borders' => [
            'allBorders' => ['borderStyle' => Border::BORDER_THIN],
            'outline' => ['borderStyle' => Border::BORDER_MEDIUM],
        ]]);
        $this->style($row, $first + 2, $row + count($sources) * count($destinations), $last, ['alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'indent' => 1]]);

        foreach ($sources as $source) {
            foreach ($destinations as $position => $destination) {
                if ($position === 0) {
                    $this->put($row, $first, $source['title']);
                    // One box for the plant, with a line above its first destination.
                    $this->style($row, $first, $row + count($destinations) - 1, $first, ['borders' => ['horizontal' => ['borderStyle' => Border::BORDER_NONE]]]);
                    $this->style($row, $first, $row, $last, ['borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM]]]);
                }

                $this->put($row, $first + 1, $destination['name']);
                $this->putNumbers($row, $first + 2, $columns, $source['plantIds'], $destination['id']);
                $this->style($row, $first, $row, $first + 1, ['alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
                $this->style($row, $first + 2, $row, $last, ['numberFormat' => ['formatCode' => '#,##0;-#,##0;"-"']]);
                $row++;
            }
        }

        $this->put($row, $first, 'TOTAL');
        $this->putNumbers($row, $first + 2, $columns, $this->plantIds($sources));
        $this->style($row, $first, $row, $last, [
            ...$this->fill(self::PALE),
            'font' => ['bold' => true],
            'numberFormat' => ['formatCode' => '#,##0'],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM], 'bottom' => ['borderStyle' => Border::BORDER_DOUBLE]],
        ]);
        $this->style($row, $first, $row, $first, ['alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);

        return $row;
    }

    /**
     * What was dispatched from every plant, and what the numbers leave out.
     *
     * @param  list<Source>  $sources
     */
    private function addGrandTotal(int $row, array $sources): void
    {
        $this->put($row, self::LEFT, 'ALL PLANTS');
        $this->putNumbers($row, self::LEFT + 2, array_keys(self::WAREHOUSE), $this->plantIds($sources));
        $this->style($row, self::LEFT, $row, self::LEFT_END, [
            'numberFormat' => ['formatCode' => '#,##0;-#,##0;"-"'],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'indent' => 1],
        ]);
        $this->style($row, self::LEFT, $row, self::LEFT, ['alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'indent' => 0]]);

        $this->put($row + 1, self::LEFT, __('As of :date', ['date' => now()->format('M j, Y g:i A')]));

        if ($this->report['carriedOver'] > 0) {
            $this->put($row + 2, self::LEFT, __('Not counted here: :count trips carried over from earlier months', ['count' => $this->report['carriedOver']]));
        }

        $this->style($row, self::LEFT, $row + 2, self::LEFT_END, ['font' => ['color' => ['rgb' => '7F7F7F']]]);
        // This row is as high as the column titles beside it.
        $this->style($row + 2, self::LEFT, $row + 2, self::LEFT, ['alignment' => ['vertical' => Alignment::VERTICAL_TOP]]);
    }

    /**
     * @param  list<string>  $columns
     * @param  list<int>  $plantIds
     */
    private function putNumbers(int $row, int $first, array $columns, array $plantIds, ?int $destinationId = null): void
    {
        $trips = array_filter($this->report['trips'], fn (array $trip): bool => in_array($trip['plantId'], $plantIds, true)
            && ($destinationId === null || $trip['destinationId'] === $destinationId));

        foreach ($columns as $position => $column) {
            $this->put($row, $first + $position, (int) array_sum(array_column($trips, $column)));
        }
    }

    private function put(int $row, int $column, int|string $value): void
    {
        $this->cells[$row][$column] = $value;
    }

    /**
     * @param  array<string, mixed>  $style
     */
    private function style(int $fromRow, int $fromColumn, int $toRow, int $toColumn, array $style): void
    {
        $this->styles[] = [$this->range($fromRow, $fromColumn, $toRow, $toColumn), $style];
    }

    private function range(int $fromRow, int $fromColumn, int $toRow, int $toColumn): string
    {
        return Coordinate::stringFromColumnIndex($fromColumn).$fromRow.':'.Coordinate::stringFromColumnIndex($toColumn).$toRow;
    }

    /**
     * @return array{fill: array{fillType: string, startColor: array{rgb: string}}}
     */
    private function fill(string $color): array
    {
        return ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color]]];
    }
}
