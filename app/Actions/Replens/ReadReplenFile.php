<?php

namespace App\Actions\Replens;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Reads the Planner's replenishment file. It only looks at the columns the
 * system has a place for, wherever they are on the sheet.
 *
 * @phpstan-type ReplenRow array{
 *     line: string, sheet: string, item: string, description: string, quantity: int|null, weeks: string|null, str: string,
 *     sto: string, dr: string, writtenDr: string, sources: list<string>, destinations: list<string>, date: string|null,
 *     schedule: string|null, unreadDates: list<string>, remarks: string, notes: list<string>, shippingLine: string, cv: string|null, cvCount: string
 * }
 *
 * @phpstan-import-type SheetLayout from ReadSheetLayouts
 */
class ReadReplenFile
{
    /**
     * How each column title starts. The titles get cut off or extended from
     * file to file, such as "Wks Cover" and "Planner's Remarks /Target ETA".
     */
    private const array COLUMNS = [
        'description' => '/^(product|material|item) desc/',
        'item' => '/^(material|item code)/',
        'quantity' => '/^sto q/',
        'sto' => '/^sto ?(#|no|num)/',
        'dr' => '/^dr( ?#| no| num|$)/',
        'cv' => '/^(#|no\.?|number) ?(of )?(cv|con)/',
        'source' => '/^source pl/',
        'destination' => '/^dest/',
        'weeks' => '/^(wks?|weeks?) co/',
        'date' => '/^sto dat/',
        'remarks' => '/^planner\W?s? rem/',
        'notes' => '/^remarks?$/',
        'shippingLine' => '/^requested ship/',
        'schedule' => '/^planned disp/',
        'str' => '/^str( ?#| no| num| ref|$)/',
    ];

    private const array REQUIRED = [
        'item' => 'Material', 'description' => 'Product Description', 'quantity' => 'STO Qty', 'sto' => 'STO #',
        'dr' => 'DR', 'cv' => '# of CV', 'source' => 'Source Plant', 'destination' => 'Destination',
    ];

    /** The titles are near the top, sometimes below a heading. */
    private const int TITLE_ROWS = 30;

    /** How far after the last title a note without a title can be. */
    private const int UNTITLED_COLUMNS = 5;

    public function __construct(private ReadSheetLayouts $readLayouts) {}

    /**
     * Reads every visible sheet that has all the titles. Planners keep old
     * dates in the same file as hidden sheets.
     *
     * @return array{error: string|null, sheets: list<string>, rows: list<ReplenRow>, hiddenRows: int}
     */
    public function handle(string $path): array
    {
        try {
            $layouts = $this->readLayouts->handle($path);
            $workbook = (new Xlsx)
                ->setReadDataOnly(true)
                ->setReadEmptyCells(false)
                ->setLoadSheetsOnly(array_map(strval(...), array_keys($layouts)))
                ->load($path);
        } catch (Throwable $exception) {
            report($exception);

            return $this->failed(__('This file could not be read. Open it in Excel, save it as .xlsx and upload it again.'));
        }

        $found = [];
        $missing = array_values(self::REQUIRED);

        foreach ($workbook->getAllSheets() as $sheet) {
            [$titleRow, $columns] = $this->findTitles($sheet);
            $missingHere = array_values(array_diff_key(self::REQUIRED, $columns));

            if ($missingHere === []) {
                $found[] = [$sheet, $titleRow, $columns];
            } elseif (count($missingHere) < count($missing)) {
                $missing = $missingHere;
            }
        }

        if ($found === []) {
            return $this->failed(__('These columns were not found in the file: :columns.', ['columns' => implode(', ', $missing)]));
        }

        $rows = [];
        $hidden = 0;

        foreach ($found as [$sheet, $titleRow, $columns]) {
            $read = $this->readRows($sheet, $layouts[$sheet->getTitle()], $titleRow, $columns, count($found) > 1);
            array_push($rows, ...$read['rows']);
            $hidden += $read['hiddenRows'];
        }

        return [
            'error' => null,
            'sheets' => array_map(fn (array $sheet): string => $sheet[0]->getTitle(), $found),
            'rows' => $rows,
            'hiddenRows' => $hidden,
        ];
    }

    /**
     * @return array{error: string, sheets: list<string>, rows: list<ReplenRow>, hiddenRows: int}
     */
    private function failed(string $error): array
    {
        return ['error' => $error, 'sheets' => [], 'rows' => [], 'hiddenRows' => 0];
    }

    /**
     * The row with the most known titles, and the column numbers of each.
     *
     * @return array{int, array<string, list<int>>}
     */
    private function findTitles(Worksheet $sheet): array
    {
        $best = [0, []];
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        for ($row = 1; $row <= min(self::TITLE_ROWS, $sheet->getHighestDataRow()); $row++) {
            $columns = [];

            for ($column = 1; $column <= $lastColumn; $column++) {
                $title = Str::lower(Str::squish($this->text($sheet, $column, $row)));

                foreach (self::COLUMNS as $name => $pattern) {
                    if ($title !== '' && preg_match($pattern, $title) === 1) {
                        $columns[$name][] = $column;

                        break;
                    }
                }
            }

            if (count($columns) > count($best[1])) {
                $best = [$row, $columns];
            }
        }

        return $best;
    }

    /**
     * @param  SheetLayout  $layout
     * @param  array<string, list<int>>  $columns
     * @param  bool  $namesSheet  Whether a row number needs the name of its sheet.
     * @return array{rows: list<ReplenRow>, hiddenRows: int}
     */
    private function readRows(Worksheet $sheet, array $layout, int $titleRow, array $columns, bool $namesSheet): array
    {
        $rows = [];
        $hidden = 0;
        $title = $sheet->getTitle();
        $containerStarts = $this->mergedStarts($layout['merges'], $columns['cv'][0]);
        $noteStarts = [];

        foreach ([...$columns['notes'] ?? [], ...$this->untitledColumns($sheet, $titleRow)] as $column) {
            $noteStarts[$column] = $this->mergedStarts($layout['merges'], $column);
        }

        for ($line = $titleRow + 1; $line <= $sheet->getHighestDataRow(); $line++) {
            $values = fn (string $name): array => array_values(array_filter(
                array_map(fn (int $column): string => $this->text($sheet, $column, $line), $columns[$name] ?? []),
                fn (string $value): bool => $value !== '',
            ));
            $first = fn (string $name): string => $values($name)[0] ?? '';

            // Blank lines and totals have neither.
            if ($first('item') === '' && $first('sto') === '') {
                continue;
            }

            if (isset($layout['hiddenRows'][$line])) {
                $hidden++;

                continue;
            }

            $start = $containerStarts[$line] ?? $line;
            $count = $this->text($sheet, $columns['cv'][0], $start);
            $dates = array_map($this->date(...), ['date' => $first('date'), 'schedule' => $first('schedule')]);

            $rows[] = [
                'line' => $namesSheet ? "{$title} {$line}" : (string) $line,
                'sheet' => $title,
                'item' => $first('item'),
                'description' => Str::squish($first('description')),
                'quantity' => $this->wholeNumber($first('quantity')),
                'weeks' => is_numeric($first('weeks')) ? (string) round((float) $first('weeks'), 2) : null,
                'str' => $first('str'),
                'sto' => $first('sto'),
                'dr' => $this->drNumber($first('dr')),
                'writtenDr' => $first('dr'),
                'sources' => $values('source'),
                'destinations' => $values('destination'),
                'date' => $dates['date'],
                'schedule' => $dates['schedule'],
                'unreadDates' => array_values(array_filter(
                    array_map($first, array_keys($dates, null, true)),
                    fn (string $written): bool => $written !== '',
                )),
                'remarks' => $first('remarks'),
                'notes' => $this->notes($sheet, $noteStarts, $line),
                'shippingLine' => $first('shippingLine'),
                'cv' => $count === '' ? null : "{$title} {$start}",
                'cvCount' => $count,
            ];
        }

        return ['rows' => $rows, 'hiddenRows' => $hidden];
    }

    /**
     * "TO FOLLOW" is no number yet, and "82553612 (PARTIAL DR)" is still DR
     * 82553612.
     */
    private function drNumber(string $written): string
    {
        $number = trim((string) preg_replace('/\s*\(.*\)\s*$/s', '', $written));

        return preg_match('/^(dr )?(to follow|tba|tbf|n\/?a|-+)$/i', $number) === 1 ? '' : $number;
    }

    /**
     * Planners write notes, such as "PLEASE COLOAD SLIPSHEET", next to the
     * table in a column without a title.
     *
     * @return list<int>
     */
    private function untitledColumns(Worksheet $sheet, int $titleRow): array
    {
        $untitled = [];
        $lastTitle = 0;

        for ($column = 1; $column <= Coordinate::columnIndexFromString($sheet->getHighestDataColumn()); $column++) {
            if ($this->text($sheet, $column, $titleRow) === '') {
                $untitled[] = $column;
            } else {
                $lastTitle = $column;
            }
        }

        return array_values(array_filter($untitled, fn (int $column): bool => $column <= $lastTitle + self::UNTITLED_COLUMNS));
    }

    /**
     * The notes of one line. Numbers are the Planner's own computations.
     *
     * @param  array<int, array<int, int>>  $noteStarts  The merged cells of each column with notes.
     * @return list<string>
     */
    private function notes(Worksheet $sheet, array $noteStarts, int $line): array
    {
        $notes = [];

        foreach ($noteStarts as $column => $starts) {
            $note = Str::squish($this->text($sheet, $column, $starts[$line] ?? $line));

            if ($note !== '' && ! is_numeric($note)) {
                $notes[] = $note;
            }
        }

        return $notes;
    }

    /**
     * One merged "# of CV" cell is one container. This gives the first line of
     * the merged cell for every line it covers.
     *
     * @param  list<string>  $merges
     * @return array<int, int>
     */
    private function mergedStarts(array $merges, int $column): array
    {
        $starts = [];

        foreach ($merges as $range) {
            [[$fromColumn, $fromLine], [$toColumn, $toLine]] = Coordinate::rangeBoundaries($range);

            if ($fromColumn <= $column && $column <= $toColumn) {
                foreach (range((int) $fromLine, (int) $toLine) as $line) {
                    $starts[$line] = (int) $fromLine;
                }
            }
        }

        return $starts;
    }

    /**
     * A formula gives the result Excel saved, so links to other files work.
     */
    private function value(Worksheet $sheet, int $column, int $row): mixed
    {
        if (! $sheet->cellExists([$column, $row])) {
            return null;
        }

        $cell = $sheet->getCell([$column, $row]);
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();

        return $value instanceof RichText ? $value->getPlainText() : $value;
    }

    private function text(Worksheet $sheet, int $column, int $row): string
    {
        $value = $this->value($sheet, $column, $row);

        // Long numbers, such as an STO #, must not turn into 4.7E+9.
        if (is_float($value) && floor($value) === $value) {
            return number_format($value, 0, '', '');
        }

        $text = is_scalar($value) ? trim((string) $value) : '';

        return in_array($text, ['#N/A', '#REF!', '#VALUE!', '#NAME?', '#DIV/0!', '#NULL!', '#NUM!'], true) ? '' : $text;
    }

    private function wholeNumber(string $value): ?int
    {
        $value = str_replace(',', '', $value);

        return ctype_digit($value) && strlen($value) <= 8 ? (int) $value : null;
    }

    private function date(string $value): ?string
    {
        if (is_numeric($value)) {
            return (float) $value >= 1 && (float) $value < 2_958_466
                ? Date::excelToDateTimeObject((float) $value)->format('Y-m-d')
                : null;
        }

        foreach (['!Y-m-d', '!j-M-Y', '!j-M-y', '!M j, Y'] as $format) {
            if ($value !== '' && CarbonImmutable::hasFormat($value, ltrim($format, '!'))) {
                return CarbonImmutable::createFromFormat($format, $value)?->format('Y-m-d');
            }
        }

        return null;
    }
}
