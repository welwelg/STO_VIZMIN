<?php

namespace App\Actions\Replens;

use App\Concerns\ReadsExcelCells;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Reads the Planner's replenishment file, or the loading plan of a toller. It
 * only looks at the columns the system has a place for, wherever they are on
 * the sheet.
 *
 * @phpstan-type ReplenRow array{
 *     line: string, sheet: string, item: string, description: string, quantity: int|null, weeks: string|null, unreadWeeks: string, str: string,
 *     sto: string, dr: string, writtenDr: string, sources: list<string>, destinations: list<string>, date: string|null,
 *     schedule: string|null, unreadDates: list<string>, remarks: string, notes: list<string>, shippingLine: string, cv: string|null, cvCount: string,
 *     isLoadingPlan: bool, booking: string|null, mode: string, plate: string, callTime: string, status: string
 * }
 *
 * @phpstan-import-type SheetLayout from ReadSheetLayouts
 */
class ReadReplenFile
{
    use ReadsExcelCells;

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

    /** What a loading plan has instead, or more. "# of trips" tells it apart. */
    private const array LOADING_PLAN_COLUMNS = [
        'cv' => '/^(#|no\.?|number) ?(of )?trip/',
        'shippingLine' => '/^shipping line/',
        'schedule' => '/^dispatch sched/',
        'booking' => '/^booking date/',
        'mode' => '/^shipment mode/',
        'plate' => '/^plate/',
        'callTime' => '/^call time/',
        'status' => '/^(status (at )?warehouse|warehouse status)/',
    ];

    private const array REQUIRED = [
        'item' => 'Material', 'description' => 'Product Description', 'quantity' => 'STO Qty', 'sto' => 'STO #',
        'dr' => 'DR', 'cv' => '# of CV or # of trips', 'source' => 'Source Plant', 'destination' => 'Destination',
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
     * @return array{error: string|null, sheets: list<string>, rows: list<ReplenRow>, hiddenRows: int, noQuantity: list<string>, notItems: list<string>}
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
            [$titleRow, $columns, $isLoadingPlan] = $this->findTitles($sheet);
            $missingHere = array_values(array_diff_key(self::REQUIRED, $columns));

            if ($missingHere === []) {
                $found[] = [$sheet, $titleRow, $columns, $isLoadingPlan];
            } elseif (count($missingHere) < count($missing)) {
                $missing = $missingHere;
            }
        }

        if ($found === []) {
            return $this->failed(__('These columns were not found in the file: :columns.', ['columns' => implode(', ', $missing)]));
        }

        $rows = [];
        $hidden = 0;
        $noQuantity = [];
        $notItems = [];

        foreach ($found as [$sheet, $titleRow, $columns, $isLoadingPlan]) {
            $read = $this->readRows($sheet, $layouts[$sheet->getTitle()], $titleRow, $columns, $isLoadingPlan, count($found) > 1);
            array_push($rows, ...$read['rows']);
            array_push($noQuantity, ...$read['noQuantity']);
            array_push($notItems, ...$read['notItems']);
            $hidden += $read['hiddenRows'];
        }

        return [
            'error' => null,
            'sheets' => array_map(fn (array $sheet): string => $sheet[0]->getTitle(), $found),
            'rows' => $rows,
            'hiddenRows' => $hidden,
            'noQuantity' => $noQuantity,
            'notItems' => $notItems,
        ];
    }

    /**
     * @return array{error: string, sheets: list<string>, rows: list<ReplenRow>, hiddenRows: int, noQuantity: list<string>, notItems: list<string>}
     */
    private function failed(string $error): array
    {
        return ['error' => $error, 'sheets' => [], 'rows' => [], 'hiddenRows' => 0, 'noQuantity' => [], 'notItems' => []];
    }

    /**
     * The row with the most known titles, the column numbers of each, and
     * whether they are those of a loading plan.
     *
     * @return array{int, array<string, list<int>>, bool}
     */
    private function findTitles(Worksheet $sheet): array
    {
        $best = [0, [], false];
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        for ($row = 1; $row <= min(self::TITLE_ROWS, $sheet->getHighestDataRow()); $row++) {
            $columns = [];
            $titles = [];

            for ($column = 1; $column <= $lastColumn; $column++) {
                $titles[$column] = Str::lower(Str::squish($this->text($sheet, $column, $row)));
            }

            $isLoadingPlan = preg_grep(self::LOADING_PLAN_COLUMNS['cv'], $titles) !== []
                && preg_grep(self::COLUMNS['cv'], $titles) === [];

            foreach (array_filter($titles) as $column => $title) {
                foreach ($isLoadingPlan ? [...self::COLUMNS, ...self::LOADING_PLAN_COLUMNS] : self::COLUMNS as $name => $pattern) {
                    if (preg_match($pattern, $title) === 1) {
                        $columns[$name][] = $column;

                        break;
                    }
                }
            }

            if (count($columns) > count($best[1])) {
                $best = [$row, $columns, $isLoadingPlan];
            }
        }

        return $best;
    }

    /**
     * @param  SheetLayout  $layout
     * @param  array<string, list<int>>  $columns
     * @param  bool  $namesSheet  Whether a row number needs the name of its sheet.
     * @return array{rows: list<ReplenRow>, hiddenRows: int, noQuantity: list<string>, notItems: list<string>}
     */
    private function readRows(Worksheet $sheet, array $layout, int $titleRow, array $columns, bool $isLoadingPlan, bool $namesSheet): array
    {
        $rows = [];
        $hidden = 0;
        $noQuantity = [];
        $notItems = [];
        $title = $sheet->getTitle();
        $containerStarts = $this->mergedStarts($layout['merges'], $columns['cv'][0]);
        $noteStarts = [];

        foreach ([...$columns['notes'] ?? [], ...$this->untitledColumns($sheet, $titleRow)] as $column) {
            $noteStarts[$column] = $this->mergedStarts($layout['merges'], $column);
        }

        // A loading plan merges what is the same for many items, such as the plate.
        $starts = [];

        foreach ($isLoadingPlan ? array_diff_key($columns, array_flip(['item', 'description', 'quantity'])) : [] as $sameColumns) {
            foreach ($sameColumns as $column) {
                $starts[$column] = $this->mergedStarts($layout['merges'], $column);
            }
        }

        for ($line = $titleRow + 1; $line <= $sheet->getHighestDataRow(); $line++) {
            $values = fn (string $name): array => array_values(array_filter(
                array_map(fn (int $column): string => $this->text($sheet, $column, $starts[$column][$line] ?? $line), $columns[$name] ?? []),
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

            $name = $namesSheet ? "{$title} {$line}" : (string) $line;
            $quantity = $this->wholeNumber($first('quantity'));

            // Tollers list the CV references below the table, in the first column.
            if ($isLoadingPlan && $first('sto') === '' && $first('description') === '' && $first('quantity') === '') {
                $notItems[] = $name;

                continue;
            }

            // Tollers keep an item that was taken off, with a 0.
            if ($isLoadingPlan && $quantity === 0) {
                $noQuantity[] = $name;

                continue;
            }

            $start = $containerStarts[$line] ?? $line;
            $count = $this->text($sheet, $columns['cv'][0], $start);
            $dates = array_map($this->date(...), ['date' => $first('date'), 'schedule' => $first('schedule'), 'booking' => $first('booking')]);

            $weeks = $first('weeks');
            $hasWeeks = is_numeric($weeks) && (float) $weeks >= 0 && (float) $weeks < 100_000;

            $rows[] = [
                'line' => $name,
                'sheet' => $title,
                'item' => $first('item'),
                'description' => Str::squish($first('description')),
                'quantity' => $quantity,
                'weeks' => $hasWeeks ? (string) round((float) $weeks, 2) : null,
                'unreadWeeks' => $hasWeeks || $this->isToFollow($weeks) ? '' : $weeks,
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
                'isLoadingPlan' => $isLoadingPlan,
                'booking' => $dates['booking'],
                'mode' => $first('mode'),
                'plate' => $first('plate'),
                'callTime' => $first('callTime'),
                'status' => $first('status'),
            ];
        }

        return ['rows' => $rows, 'hiddenRows' => $hidden, 'noQuantity' => $noQuantity, 'notItems' => $notItems];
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
