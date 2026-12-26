<?php

namespace App\Exports;

use App\Actions\Shipments\ListTableRows;
use App\Enums\TableColumn;
use App\Models\StoItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Generator;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithFreezePane;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The full table with the filters of the page, as the columns of the monitoring
 * Excel file that the user may see.
 *
 * @phpstan-import-type TableFilters from ListTableRows
 */
class ShipmentTableExport extends TypedValueBinder implements FromGenerator, WithColumnFormatting, WithColumnWidths, WithCustomValueBinder, WithFreezePane, WithHeadings, WithStrictNullComparison, WithStyles, WithTitle
{
    /** @var list<TableColumn> */
    private array $columns;

    /**
     * @param  TableFilters  $filters
     */
    public function __construct(
        private ListTableRows $listRows,
        private array $filters,
        private User $user,
    ) {
        $this->columns = TableColumn::visibleTo($user);
    }

    /**
     * What to call the file, such as "STO monitoring 2026-12.xlsx".
     *
     * @param  TableFilters  $filters
     */
    public static function fileName(array $filters): string
    {
        return "STO monitoring {$filters['month']}.xlsx";
    }

    /**
     * @return Generator<int, list<CarbonInterface|float|int|string|null>>
     */
    public function generator(): Generator
    {
        /** @var StoItem $item */
        foreach ($this->listRows->handle($this->filters, $this->user)->lazy(1000) as $item) {
            $values = $this->listRows->values($item, $this->columns);
            $weeks = $values[TableColumn::WeeksCover->value];

            yield array_values([
                ...$values,
                TableColumn::Dr->value => $values[TableColumn::Dr->value] ?? 'TO FOLLOW',
                TableColumn::WeeksCover->value => is_numeric($weeks) ? (float) $weeks : $weeks,
            ]);
        }
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return array_map(fn (TableColumn $column): string => $column->label(), $this->columns);
    }

    public function title(): string
    {
        return $this->filters['month'];
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        return array_map(
            fn (): string => self::DATE_FORMAT,
            array_filter($this->columnsByLetter(), fn (TableColumn $column): bool => $column->isDate()),
        );
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return array_map(fn (TableColumn $column): int => $column->excelWidth(), $this->columnsByLetter());
    }

    /**
     * The titles and the columns up to the STO # stay in view.
     */
    public function freezePane(): string
    {
        return 'D2';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        $sheet->setAutoFilter($sheet->calculateWorksheetDimension());

        return [1 => ['font' => ['bold' => true]]];
    }

    /**
     * @return array<string, TableColumn>
     */
    private function columnsByLetter(): array
    {
        $columns = [];

        foreach ($this->columns as $position => $column) {
            $columns[Coordinate::stringFromColumnIndex($position + 1)] = $column;
        }

        return $columns;
    }
}
