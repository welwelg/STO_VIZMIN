<?php

namespace App\Actions\Sap;

use App\Concerns\ReadsExcelCells;
use App\Enums\SapField;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads the chosen columns of a SAP file, as clean text. Hidden and filtered
 * rows are included, because leaving one out can make a split container look
 * like a clear match.
 *
 * @phpstan-type SapRow array{line: int, sto: string, dr: string, cv: string, sd: string, item: string, quantity: string}
 */
class ReadSapRows
{
    use ReadsExcelCells;

    /**
     * @param  array<string, string>  $mapping  The column letter of each SapField.
     * @return list<SapRow>
     */
    public function handle(string $path, string $sheetName, int $titleRow, array $mapping): array
    {
        $sheet = (new Xlsx)
            ->setReadEmptyCells(false)
            ->setLoadSheetsOnly($sheetName)
            ->setReadFilter(new class($titleRow, array_flip($mapping)) implements IReadFilter
            {
                /**
                 * @param  array<string, string>  $letters
                 */
                public function __construct(private int $titleRow, private array $letters) {}

                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $row > $this->titleRow && isset($this->letters[$columnAddress]);
                }
            })
            ->load($path)
            ->getSheetByNameOrThrow($sheetName);

        $columns = array_map(Coordinate::columnIndexFromString(...), $mapping);
        $rows = [];

        // Looks at every cell of the sheet, so it is asked only once.
        $lastLine = $sheet->getHighestDataRow();

        for ($line = $titleRow + 1; $line <= $lastLine; $line++) {
            $read = fn (SapField $field): string => isset($columns[$field->value])
                ? $this->number($sheet, $columns[$field->value], $line)
                : '';

            $cv = $read(SapField::Cv);
            $sd = $read(SapField::Sd);
            $row = [
                'line' => $line,
                'sto' => $read(SapField::Sto),
                'dr' => $this->drNumber($read(SapField::Dr)),
                'cv' => $this->isToFollow($cv) ? '' : $cv,
                'sd' => $this->isToFollow($sd) ? '' : $sd,
                'item' => $read(SapField::Item),
                'quantity' => $read(SapField::Quantity),
            ];

            // Blank lines and totals have none of these.
            if ($row['sto'] !== '' || $row['dr'] !== '' || $row['cv'] !== '') {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Excel can show 0080012345 for the number 80012345, with a format of only
     * zeros. The zeros are part of the number.
     */
    private function number(Worksheet $sheet, int $column, int $line): string
    {
        $text = Str::limit(Str::squish($this->text($sheet, $column, $line)), 250, '');

        if (! ctype_digit($text)) {
            return $text;
        }

        $format = (string) $sheet->getParentOrThrow()
            ->getCellXfByIndex($sheet->getCell([$column, $line])->getXfIndex())
            ->getNumberFormat()
            ->getFormatCode();

        return preg_match('/^0{2,}$/', $format) === 1 ? str_pad($text, strlen($format), '0', STR_PAD_LEFT) : $text;
    }
}
