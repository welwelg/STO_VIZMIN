<?php

namespace App\Actions\OldData;

use App\Actions\Replens\ReadSheetLayouts;
use App\Concerns\ReadsExcelCells;
use App\Enums\OldDataResult;
use App\Enums\TableColumn;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Reads an old monitoring file: the 35 columns, in any order, and three more
 * when the file has them. Nothing is guessed. What cannot be read comes back
 * as a note with the row number.
 *
 * @phpstan-import-type SheetLayout from ReadSheetLayouts
 *
 * @phpstan-type OldRow array{file: string, sheet: string, line: int, month: string, values: array<string, string>}
 * @phpstan-type OldNote array{result: OldDataResult|null, message: string, rows: list<int>}
 * @phpstan-type OldSheet array{file: string, sheet: string, month: string, rows: int, trips: int|null}
 * @phpstan-type OldFile array{stops: list<string>, warnings: list<string>, sheets: list<OldSheet>, rows: list<OldRow>, notes: list<OldNote>}
 */
class ReadOldFile
{
    use ReadsExcelCells;

    /** Columns outside the 35, for what an old file cannot say otherwise. */
    public const string DELIVERED = 'delivered';

    public const string REMARKS = 'remarks';

    /** Rows with the same text here are one trip, whatever the CV Ref. says. */
    public const string GROUP = 'group';

    /** Other ways to write a title, without spaces and signs. */
    private const array OTHER_TITLES = [
        'material' => TableColumn::Item, 'materialcode' => TableColumn::Item,
        'materialdescription' => TableColumn::Description, 'itemdescription' => TableColumn::Description, 'description' => TableColumn::Description,
        'stono' => TableColumn::Sto, 'stonumber' => TableColumn::Sto,
        'drno' => TableColumn::Dr, 'drnumber' => TableColumn::Dr,
        'stoquantity' => TableColumn::Quantity, 'quantity' => TableColumn::Quantity, 'qty' => TableColumn::Quantity,
        'cv' => TableColumn::Cv, 'cvno' => TableColumn::Cv, 'cvreference' => TableColumn::Cv,
        'nooftrips' => TableColumn::Trips, 'trips' => TableColumn::Trips,
        'eta' => TableColumn::Eta, 'latesteta' => TableColumn::LatestEta, 'ata' => TableColumn::Ata,
        'discharged' => TableColumn::Discharged, 'datedischarged' => TableColumn::Discharged,
        'pierstatus' => TableColumn::Pier, 'warehousestatus' => TableColumn::Warehouse,
        'plateno' => TableColumn::Plate, 'platenumber' => TableColumn::Plate,
        'sdref' => TableColumn::Sd, 'dispatcheddate' => TableColumn::Dispatched, 'bookingnumber' => TableColumn::BookingNo,
        'wkscover' => TableColumn::WeeksCover, 'str' => TableColumn::StrRef, 'strno' => TableColumn::StrRef,
        'delivereddate' => self::DELIVERED, 'datedelivered' => self::DELIVERED, 'delivered' => self::DELIVERED,
        'remarks' => self::REMARKS, 'containergroup' => self::GROUP,
    ];

    private const array REQUIRED = [
        TableColumn::Item, TableColumn::Description, TableColumn::Sto, TableColumn::Dr, TableColumn::Quantity,
        TableColumn::Plant, TableColumn::Destination, TableColumn::Cv,
    ];

    /** The titles are near the top, sometimes below a heading. */
    private const int TITLE_ROWS = 30;

    /** With fewer known titles, a sheet is something else, such as a summary. */
    private const int FEWEST_TITLES = 5;

    private const array MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

    public function __construct(private ReadSheetLayouts $readLayouts) {}

    /**
     * @return OldFile The rows in a note are positions in the list of rows.
     */
    public function handle(string $path): array
    {
        $file = basename($path);
        $result = ['stops' => [], 'warnings' => [], 'sheets' => [], 'rows' => [], 'notes' => []];

        try {
            $layouts = $this->readLayouts->handle($path);
            $reader = (new Xlsx)->setReadDataOnly(true)->setReadEmptyCells(false);
            $hiddenSheets = array_diff($reader->listWorksheetNames($path), array_map(strval(...), array_keys($layouts)));
            $workbook = $reader->setLoadSheetsOnly(array_map(strval(...), array_keys($layouts)))->load($path);
        } catch (Throwable $exception) {
            report($exception);

            return [...$result, 'stops' => [__('This file could not be read. Open it in Excel and save it as .xlsx.')]];
        }

        if ($hiddenSheets !== []) {
            $result['warnings'][] = __('These hidden sheets are not included: :sheets.', ['sheets' => implode(', ', $hiddenSheets)]);
        }

        foreach ($workbook->getAllSheets() as $sheet) {
            $name = $sheet->getTitle();
            [$titleRow, $columns, $unknown] = $this->findTitles($sheet);

            if (count($columns) < self::FEWEST_TITLES) {
                $result['warnings'][] = __('Sheet ":sheet" is not included, because it does not have the titles of the monitoring table.', ['sheet' => $name]);

                continue;
            }

            $missing = array_filter(self::REQUIRED, fn (TableColumn $column): bool => ! isset($columns[$column->value]));
            $repeated = array_keys(array_filter($columns, fn (array $found): bool => count($found) > 1));
            $month = $this->monthOf($name, $file);

            if ($missing !== []) {
                $result['stops'][] = __('Sheet ":sheet" does not have these columns: :columns.', ['sheet' => $name, 'columns' => $this->labels(array_column($missing, 'value'))]);
            }

            if ($repeated !== []) {
                $result['stops'][] = __('Sheet ":sheet" has these columns more than once: :columns.', ['sheet' => $name, 'columns' => $this->labels($repeated)]);
            }

            if ($month === null) {
                $result['stops'][] = __('The month of sheet ":sheet" is not clear. Put it in the name of the sheet or file, such as "December 2026".', ['sheet' => $name]);
            }

            if ($missing !== [] || $repeated !== [] || $month === null) {
                continue;
            }

            if ($unknown !== []) {
                $result['warnings'][] = __('Sheet ":sheet": these columns are not imported: :columns.', ['sheet' => $name, 'columns' => implode(', ', $unknown)]);
            }

            $offset = count($result['rows']);
            $read = $this->readRows($sheet, $layouts[$name], $titleRow, array_map(fn (array $found): int => $found[0], $columns), $file, $month);

            if ($read['hidden'] > 0) {
                $result['warnings'][] = __('Sheet ":sheet": :count hidden or filtered rows are included.', ['sheet' => $name, 'count' => $read['hidden']]);
            }

            array_push($result['rows'], ...$read['rows']);

            foreach ($read['notes'] as $note) {
                $result['notes'][] = [...$note, 'rows' => array_map(fn (int $row): int => $row + $offset, $note['rows'])];
            }

            $trips = array_filter(array_map(
                fn (array $row): string => $row['values'][TableColumn::Trips->value],
                $read['rows'],
            ), is_numeric(...));
            $result['sheets'][] = [
                'file' => $file,
                'sheet' => $name,
                'month' => $month,
                'rows' => count($read['rows']),
                'trips' => $trips === [] ? null : (int) round(array_sum(array_map(floatval(...), $trips))),
            ];
        }

        $workbook->disconnectWorksheets();

        return $result;
    }

    /**
     * How a column is called in messages.
     */
    public static function label(string $column): string
    {
        return match ($column) {
            self::DELIVERED => 'Delivered Date',
            self::REMARKS => 'Remarks',
            self::GROUP => 'Container Group',
            default => TableColumn::from($column)->label(),
        };
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function labels(array $columns): string
    {
        return implode(', ', array_map(self::label(...), $columns));
    }

    /**
     * The row with the most known titles, where each column is, and the titles
     * that are not known.
     *
     * @return array{int, array<string, list<int>>, list<string>}
     */
    private function findTitles(Worksheet $sheet): array
    {
        $titles = self::OTHER_TITLES;

        foreach (TableColumn::cases() as $column) {
            $titles[$this->plainTitle($column->label())] = $column;
        }

        $best = [0, [], []];
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $lastRow = min(self::TITLE_ROWS, $sheet->getHighestDataRow());

        for ($row = 1; $row <= $lastRow; $row++) {
            $columns = [];
            $unknown = [];

            for ($column = 1; $column <= $lastColumn; $column++) {
                $written = Str::squish($this->text($sheet, $column, $row));
                $known = $titles[$this->plainTitle($written)] ?? null;

                if ($known !== null) {
                    $columns[$known instanceof TableColumn ? $known->value : $known][] = $column;
                } elseif ($written !== '') {
                    $unknown[] = $written;
                }
            }

            if (count($columns) > count($best[1])) {
                $best = [$row, $columns, $unknown];
            }
        }

        return $best;
    }

    private function plainTitle(string $title): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', Str::lower($title));
    }

    /**
     * The month in the name of the sheet, or else of the file. "DEC" on the
     * sheet and "2026" on the file go together.
     */
    private function monthOf(string $sheet, string $file): ?string
    {
        $years = $this->yearsIn($sheet) ?: $this->yearsIn($file);
        $months = $this->monthsIn($sheet) ?: $this->monthsIn($file);

        return count($years) === 1 && count($months) === 1 ? "{$years[0]}-{$months[0]}" : null;
    }

    /**
     * @return list<string>
     */
    private function yearsIn(string $name): array
    {
        preg_match_all('/(?<!\d)(20\d\d)(?=\D|$|(?:0[1-9]|1[0-2])(?!\d))/', $name, $found);

        return array_values(array_unique($found[1]));
    }

    /**
     * @return list<string> Such as "12".
     */
    private function monthsIn(string $name): array
    {
        preg_match_all('/(?<![a-z])('.implode('|', self::MONTHS).')(?:uary|ruary|ch|il|e|y|ust|t|tember|ober|ember)?(?![a-z])/', Str::lower($name), $words);
        preg_match_all('/(?<!\d)20\d\d[-_. ]?(0[1-9]|1[0-2])(?!\d)/', $name, $numbers);

        return array_values(array_unique([
            ...array_map(fn (string $word): string => sprintf('%02d', (int) array_search($word, self::MONTHS, true) + 1), $words[1]),
            ...$numbers[1],
        ]));
    }

    /**
     * @param  SheetLayout  $layout
     * @param  array<string, int>  $columns
     * @return array{rows: list<OldRow>, notes: list<OldNote>, hidden: int}
     */
    private function readRows(Worksheet $sheet, array $layout, int $titleRow, array $columns, string $file, string $month): array
    {
        $rows = [];
        $notes = [];
        $hidden = 0;
        $starts = $this->mergedStarts($layout['merges'], $columns);

        // Asked once, because it goes through every cell of the sheet.
        $lastLine = $sheet->getHighestDataRow();

        for ($line = $titleRow + 1; $line <= $lastLine; $line++) {
            $written = fn (TableColumn $column): string => $this->text($sheet, $columns[$column->value], $line);

            // Blank lines and totals have neither.
            if ($written(TableColumn::Item) === '' && $written(TableColumn::Sto) === '') {
                continue;
            }

            $hidden += isset($layout['hiddenRows'][$line]) ? 1 : 0;
            $values = [];

            foreach ([...array_column(TableColumn::cases(), 'value'), self::DELIVERED, self::REMARKS, self::GROUP] as $name) {
                $value = isset($columns[$name]) ? $this->text($sheet, $columns[$name], $starts[$name][$line] ?? $line) : '';
                [$values[$name], $problems] = $this->clean($name, $value);

                foreach ($problems as [$result, $message]) {
                    $notes[] = ['result' => $result, 'message' => $message, 'rows' => [count($rows)]];
                }
            }

            $rows[] = ['file' => $file, 'sheet' => $sheet->getTitle(), 'line' => $line, 'month' => $month, 'values' => $values];
        }

        return ['rows' => $rows, 'notes' => $notes, 'hidden' => $hidden];
    }

    /**
     * One merged cell, such as a CV Ref. beside four items, counts for every
     * line it covers. A quantity is never repeated, because it would be added
     * twice.
     *
     * @param  list<string>  $merges
     * @param  array<string, int>  $columns
     * @return array<string, array<int, int>> The first line of the merged cell, by column and line.
     */
    private function mergedStarts(array $merges, array $columns): array
    {
        $names = array_flip(array_diff_key($columns, [TableColumn::Quantity->value => true, TableColumn::Trips->value => true]));
        $starts = [];

        foreach ($merges as $range) {
            [[$column, $fromLine], [, $toLine]] = Coordinate::rangeBoundaries($range);

            if (isset($names[$column])) {
                foreach (range((int) $fromLine, (int) $toLine) as $line) {
                    $starts[$names[$column]][$line] = (int) $fromLine;
                }
            }
        }

        return $starts;
    }

    /**
     * @return array{string, list<array{OldDataResult|null, string}>} The value and what is wrong with it.
     */
    private function clean(string $name, string $value): array
    {
        $column = TableColumn::tryFrom($name);

        if ($name === self::DELIVERED || $column?->isDate() === true) {
            return $this->date(self::label($name), $value);
        }

        if ($column === TableColumn::CriticalRdd || $column === TableColumn::Plan) {
            return $this->freeText(self::label($name), $value);
        }

        // A formula that points to a blank cell gives 0.
        $isBlank = $value === '0' || $this->isToFollow($value);

        return [match ($column) {
            TableColumn::Dr => $value === '0' ? '' : $this->drNumber($value),
            TableColumn::Quantity => str_replace(',', '', $value),
            TableColumn::Item, TableColumn::Description, TableColumn::Sto, TableColumn::WeeksCover => Str::squish($value),
            default => $isBlank ? '' : Str::squish($value),
        }, []];
    }

    /**
     * These are free text, but Excel turns a typed date into a number.
     *
     * @return array{string, list<array{OldDataResult|null, string}>}
     */
    private function freeText(string $label, string $value): array
    {
        if (! is_numeric($value) || (float) $value < 43_831 || (float) $value >= 49_675) {
            return [$value, []];
        }

        $date = Date::excelToDateTimeObject((float) $value)->format('M j, Y');

        return [$date, [[null, __('The :column is a date in Excel. It is saved as the text ":date".', ['column' => $label, 'date' => $date])]]];
    }

    /**
     * A real date, or a text that can only mean one date. 12/05/2026 can be
     * December 5 or May 12, so it is not guessed.
     *
     * @return array{string, list<array{OldDataResult|null, string}>}
     */
    private function date(string $label, string $value): array
    {
        $value = Str::squish((string) preg_replace('/ 0?0:00(:00)?$/', '', $value));

        if ($value === '' || $value === '0' || $this->isToFollow($value)) {
            return ['', []];
        }

        if (is_numeric($value)) {
            return (float) $value >= 36_526 && (float) $value < 73_051
                ? [Date::excelToDateTimeObject((float) $value)->format('Y-m-d'), []]
                : ['', [[OldDataResult::Reject, __('The :column ":value" is not a date.', ['column' => $label, 'value' => $value])]]];
        }

        $dates = $this->possibleDates($value);

        return match (count($dates)) {
            0 => ['', [[OldDataResult::Reject, __('The :column ":value" is not a date.', ['column' => $label, 'value' => $value])]]],
            1 => [$dates[0], [[null, __('The :column is text in Excel. ":value" is read as :date.', [
                'column' => $label, 'value' => $value, 'date' => CarbonImmutable::parse($dates[0])->format('M j, Y'),
            ])]]],
            default => ['', [[OldDataResult::Unclear, __('The :column ":value" can be :first or :second. Change it to a real date in Excel.', [
                'column' => $label, 'value' => $value,
                'first' => CarbonImmutable::parse($dates[0])->format('M j, Y'),
                'second' => CarbonImmutable::parse($dates[1])->format('M j, Y'),
            ])]]],
        };
    }

    /**
     * @return list<string> As "2026-12-05".
     */
    private function possibleDates(string $value): array
    {
        if (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4}|\d{2})$/', $value, $parts) === 1) {
            [$first, $second, $year] = [(int) $parts[1], (int) $parts[2], (int) (strlen($parts[3]) === 2 ? "20{$parts[3]}" : $parts[3])];
            $dates = [];

            foreach ([[$first, $second], [$second, $first]] as [$month, $day]) {
                if (checkdate($month, $day, $year)) {
                    $dates[] = sprintf('%04d-%02d-%02d', $year, $month, $day);
                }
            }

            return array_values(array_unique($dates));
        }

        $title = Str::title($value);

        foreach (['Y-m-d', 'j-M-Y', 'j-M-y', 'j M Y', 'j F Y', 'M j, Y', 'F j, Y', 'M j Y', 'F j Y', 'M-j-Y'] as $format) {
            if (CarbonImmutable::hasFormat($title, $format)) {
                return [(string) CarbonImmutable::createFromFormat("!{$format}", $title)?->format('Y-m-d')];
            }
        }

        return [];
    }
}
