<?php

namespace App\Exports;

use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\SourcePlant;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithFreezePane;
use Maatwebsite\Excel\Concerns\WithHeadings;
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
 * Trips as the loading plan file of the team: one row per item, with one merged
 * "# of trips" cell for each container. ReadReplenFile can read it back.
 */
class LoadingPlanExport extends TypedValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithFreezePane, WithHeadings, WithStrictNullComparison, WithStyles, WithTitle
{
    /** The columns with their usual widths, in the order of the file. The remarks are last, because not everyone sees them. */
    private const array COLUMNS = [
        'Item Code' => 14, 'Product Description' => 46, 'STO #' => 14, 'DR #' => 14, 'STO Qty' => 9, 'Source Plant' => 13, 'DESTINATION' => 14,
        'SHIPPING LINE' => 20, 'PLATE #' => 12, '#OF TRIPS' => 10, 'VESSEL' => 20, 'ETD' => 9, 'STATUS WAREHOUSE' => 24, 'DISPATCH SCHEDULE' => 19,
        'BOOKING DATE' => 15, 'SHIPMENT MODE' => 16, 'CALL TIME' => 16, 'REMARKS' => 44,
    ];

    private const array DATES = ['ETD', 'DISPATCH SCHEDULE', 'BOOKING DATE'];

    /** A longer text, such as the name of a vessel, makes its column wider up to this. */
    private const int MAX_WIDTH = 60;

    /** Up to this many days are all in the file name. More days are a range. */
    private const int NAMED_DAYS = 3;

    /** @var list<string> */
    private array $columns;

    /** @var list<list<DateTimeInterface|int|string|null>> */
    private array $rows = [];

    /** @var list<array{int, int}> The first and last row of each container. */
    private array $containers = [];

    /**
     * @param  Collection<int, Shipment>  $trips  With their items.
     */
    public function __construct(Collection $trips, User $user)
    {
        $hidesRemarks = in_array('remarks', Shipment::hiddenFields($user), true);
        $this->columns = array_filter(array_keys(self::COLUMNS), fn (string $column): bool => $column !== 'REMARKS' || ! $hidesRemarks);

        foreach ($trips as $trip) {
            $first = count($this->rows) + 2;

            foreach ($trip->allocations->values() as $position => $allocation) {
                $values = $this->values($trip, $allocation, $position === 0);
                $this->rows[] = array_map(fn (string $column): DateTimeInterface|int|string|null => $values[$column], $this->columns);
            }

            if (count($this->rows) + 1 >= $first) {
                $this->containers[] = [$first, count($this->rows) + 1];
            }
        }
    }

    /**
     * What the team calls the file, such as "STO LOADING PLAN DECEMBER 26, 2026.xlsx".
     * A toller has its name after it.
     *
     * @param  list<string>  $dates  Today when it is empty.
     */
    public static function fileName(array $dates, ?SourcePlant $toller): string
    {
        $name = 'STO LOADING PLAN '.self::days($dates === [] ? [today()->toDateString()] : $dates)
            .($toller === null ? '' : ' - '.mb_strtoupper($toller->fileName()));

        // A file name cannot have these.
        return str_replace(['/', '\\', '%'], '-', $name).'.xlsx';
    }

    /**
     * Such as "DECEMBER 26, 2026", "DECEMBER 5&6, 2026", "NOVEMBER 11-12-13, 2026"
     * or "NOVEMBER 28 TO DECEMBER 6, 2026".
     *
     * @param  non-empty-list<string>  $dates
     */
    private static function days(array $dates): string
    {
        sort($dates);
        $first = CarbonImmutable::parse($dates[0]);
        $last = CarbonImmutable::parse($dates[count($dates) - 1]);

        if ($first->isSameMonth($last) && count($dates) <= self::NAMED_DAYS) {
            $days = implode(count($dates) === 2 ? '&' : '-', array_map(fn (string $date): int => CarbonImmutable::parse($date)->day, $dates));

            return mb_strtoupper($first->format('F')." {$days}, {$first->year}");
        }

        $from = $first->isSameYear($last) ? $first->format('F j') : $first->format('F j, Y');
        $to = $first->isSameMonth($last) ? $last->format('j, Y') : $last->format('F j, Y');

        return mb_strtoupper("{$from} to {$to}");
    }

    /**
     * @return list<list<DateTimeInterface|int|string|null>>
     */
    public function array(): array
    {
        return $this->rows;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return $this->columns;
    }

    public function title(): string
    {
        return 'Loading plan';
    }

    public function freezePane(): string
    {
        return 'A2';
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        $widths = [];

        foreach ($this->columns as $position => $column) {
            $longest = max(0, ...array_map(fn (mixed $value): int => is_string($value) ? mb_strlen($value) : 0, array_column($this->rows, $position)));
            $widths[$this->letter($column)] = max(self::COLUMNS[$column], min(self::MAX_WIDTH, $longest + 4));
        }

        return $widths;
    }

    public function styles(Worksheet $sheet): null
    {
        $last = count($this->rows) + 1;
        $style = fn (string $column, array $style) => $sheet->getStyle("{$this->letter($column)}2:{$this->letter($column)}{$last}")->applyFromArray($style);
        $fill = fn (string $color): array => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color]];

        $sheet->getStyle($sheet->calculateWorksheetDimension())->applyFromArray([
            'font' => ['name' => 'Calibri', 'size' => 10],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $sheet->getStyle('A1:'.Coordinate::stringFromColumnIndex(count($this->columns)).'1')->applyFromArray([
            'font' => ['italic' => true, 'underline' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => $fill('548235'),
        ]);
        $sheet->getStyle($this->letter('CALL TIME').'1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '000000']],
            'fill' => $fill('FFFF00'),
        ]);

        $style('Item Code', ['font' => ['color' => ['rgb' => '002060']]]);
        $style('STO Qty', ['numberFormat' => ['formatCode' => '#,##0']]);
        $style('#OF TRIPS', ['font' => ['color' => ['rgb' => 'FF0000']], 'fill' => $fill('FFFF00')]);

        foreach (['STO #', 'DR #'] as $column) {
            $style($column, ['font' => ['color' => ['rgb' => '9C0006']], 'fill' => $fill('FFC7CE')]);

            // They are text, so Excel does not change them. That is not a mistake to mark.
            for ($row = 2; $row <= $last; $row++) {
                $sheet->getCell($this->letter($column).$row)->getIgnoredErrors()->setNumberStoredAsText(true);
            }
        }

        foreach (self::DATES as $column) {
            $style($column, ['numberFormat' => ['formatCode' => 'd-mmm']]);
        }

        $style('DISPATCH SCHEDULE', ['font' => ['bold' => true, 'color' => ['rgb' => 'FF0000']]]);

        foreach ($this->containers as [$from, $to]) {
            if ($from < $to) {
                $sheet->mergeCells("{$this->letter('#OF TRIPS')}{$from}:{$this->letter('#OF TRIPS')}{$to}");
            }
        }

        // The team keeps it in the file, but hidden.
        $sheet->getColumnDimension($this->letter('Product Description'))->setVisible(false);
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(1, 1);

        return null;
    }

    /**
     * One row, by column title.
     *
     * @return array<string, DateTimeInterface|int|string|null>
     */
    private function values(Shipment $trip, ShipmentAllocation $allocation, bool $isFirst): array
    {
        $item = $allocation->item;
        $sto = $item?->dr?->sto;

        return [
            'Item Code' => $item?->product?->item_code,
            'Product Description' => $item?->product?->description,
            'STO #' => $sto?->sto_number,
            // To follow.
            'DR #' => $item->dr->dr_number ?? 'TF',
            'STO Qty' => $allocation->quantity,
            'Source Plant' => $this->upper($sto?->sourcePlant?->name),
            'DESTINATION' => $this->upper($sto?->destination?->name),
            // Such as "2GO/RNE". Some truckers have the same name as the line.
            'SHIPPING LINE' => $this->upper(implode('/', array_unique(array_filter([$trip->shippingLine?->name, $trip->trucker?->name])))),
            'PLATE #' => $trip->plate_number,
            '#OF TRIPS' => $isFirst ? 1 : null,
            'VESSEL' => $this->upper($trip->vessel),
            'ETD' => $trip->etd,
            'STATUS WAREHOUSE' => $this->upper($trip->warehouseStatus?->name),
            'DISPATCH SCHEDULE' => $trip->dispatch_schedule,
            'BOOKING DATE' => $trip->booking_date,
            'SHIPMENT MODE' => $this->upper($trip->shipmentMode?->name),
            'CALL TIME' => implode('-', array_map($this->time(...), array_filter([$trip->call_time_from, $trip->call_time_to]))) ?: null,
            'REMARKS' => implode(', ', array_unique(array_filter([$trip->dispatch_remarks, $trip->remarks]))) ?: null,
        ];
    }

    /**
     * 07:00 as "0700H".
     */
    private function time(string $time): string
    {
        return str_replace(':', '', substr($time, 0, 5)).'H';
    }

    private function upper(?string $text): ?string
    {
        return $text === null || $text === '' ? null : mb_strtoupper($text);
    }

    private function letter(string $column): string
    {
        return Coordinate::stringFromColumnIndex((int) array_search($column, $this->columns, true) + 1);
    }
}
