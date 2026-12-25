<?php

namespace App\Actions\Sap;

use App\Concerns\ReadsExcelCells;
use App\Enums\SapField;
use App\Models\SapColumnTitle;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Finds the table in a SAP file and says which column is which.
 *
 * @phpstan-type SapColumn array{letter: string, title: string}
 * @phpstan-type SapLayout array{sheet: string, otherSheets: list<string>, titleRow: int, columns: list<SapColumn>}
 */
class FindSapColumns
{
    use ReadsExcelCells;

    /** The titles are near the top, sometimes below a heading. */
    private const int TITLE_ROWS = 30;

    /** More than this does not fit in the memory of the server. */
    private const int MAX_ROWS = 50_000;

    /**
     * @return SapLayout
     *
     * @throws DomainException With a message for the user.
     */
    public function handle(string $path): array
    {
        $visible = collect((new Xlsx)->listWorksheetInfo($path))
            ->where('sheetState', Worksheet::SHEETSTATE_VISIBLE)
            ->pluck('totalRows', 'worksheetName');

        $workbook = (new Xlsx)
            ->setReadDataOnly(true)
            ->setReadEmptyCells(false)
            ->setLoadSheetsOnly(array_map(strval(...), $visible->keys()->all()))
            ->setReadFilter(new class(self::TITLE_ROWS) implements IReadFilter
            {
                public function __construct(private int $lastRow) {}

                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $row <= $this->lastRow;
                }
            })
            ->load($path);

        $best = null;
        $bestScore = [0, 0];
        $withData = [];

        foreach ($workbook->getAllSheets() as $sheet) {
            foreach (range(1, min(self::TITLE_ROWS, $sheet->getHighestDataRow())) as $row) {
                $columns = $this->columns($sheet, $row);

                if ($columns === []) {
                    continue;
                }

                $withData[$sheet->getTitle()] = true;
                $score = [count($this->suggest($columns)), count($columns)];

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = ['sheet' => $sheet->getTitle(), 'titleRow' => $row, 'columns' => $columns];
                }
            }
        }

        if ($best === null) {
            throw new DomainException(__('This file is empty.'));
        }

        if ($visible->get($best['sheet']) > self::MAX_ROWS) {
            throw new DomainException(__('This file has more than :count rows. Split it into smaller files, or delete the empty rows below the table.', [
                'count' => number_format(self::MAX_ROWS),
            ]));
        }

        return [
            ...$best,
            'otherSheets' => array_values(array_diff(array_map(strval(...), array_keys($withData)), [$best['sheet']])),
        ];
    }

    /**
     * The column of each field, by what users chose before and then by the
     * known titles. A field with two possible columns is left for the user.
     *
     * @param  list<SapColumn>  $columns
     * @return array<string, string> The column letter of each SapField.
     */
    public function suggest(array $columns): array
    {
        $remembered = $this->remembered();
        $chosen = [];
        $known = [];

        foreach ($columns as ['letter' => $letter, 'title' => $title]) {
            $title = SapField::cleanTitle($title);

            if ($remembered->has($title)) {
                $field = $remembered->get($title);

                if ($field !== null) {
                    $chosen[$field->value][] = $letter;
                }
            } elseif (($field = SapField::fromTitle($title)) !== null) {
                $known[$field->value][] = $letter;
            }
        }

        $mapping = [];

        foreach (SapField::cases() as $field) {
            $letters = $chosen[$field->value] ?? $known[$field->value] ?? [];

            if (count($letters) === 1) {
                $mapping[$field->value] = $letters[0];
            }
        }

        return $mapping;
    }

    /**
     * @return Collection<string, SapField|null>
     */
    private function remembered(): Collection
    {
        return once(fn (): Collection => SapColumnTitle::query()->get()
            ->mapWithKeys(fn (SapColumnTitle $title): array => [$title->title => $title->field]));
    }

    /**
     * @return list<SapColumn>
     */
    private function columns(Worksheet $sheet, int $row): array
    {
        $columns = [];

        foreach (range(1, Coordinate::columnIndexFromString($sheet->getHighestDataColumn())) as $column) {
            $title = Str::limit(Str::squish($this->text($sheet, $column, $row)), 200);

            if ($title !== '') {
                $columns[] = ['letter' => Coordinate::stringFromColumnIndex($column), 'title' => $title];
            }
        }

        return $columns;
    }
}
